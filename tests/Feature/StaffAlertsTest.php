<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffNotifications;
use App\Filament\Resources\StaffAlerts\Pages\ListStaffAlerts;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Jobs\IssueCertificate;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\Lesson;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StaffAlert;
use App\Models\User;
use App\Notifications\StaffAlertMail;
use App\Services\Commerce\OrderService;
use App\Services\CompanyService;
use App\Services\StaffAlertChecks;
use App\Services\StaffAlerts;
use App\Support\AlertEvents;
use App\Support\AlertHooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner', 'editor', 'facilitator', 'group_leader'] as $role) {
            Role::findOrCreate($role);
        }
        Setting::put('single_session', false);
        Setting::put('scheduler_seen_at', now()->toIso8601String());
        Setting::put('staff_alert_version', trim(file_get_contents(base_path('VERSION'))));
        Notification::fake();
    }

    private function choose(array $settings): void
    {
        Setting::put('staff_alerts', $settings + ['emails' => ['one@acpm.test', 'two@acpm.test']]);
    }

    private function user(string $email, string $role = 'learner', string $name = 'Sam Person'): User
    {
        return tap(User::create(['name' => $name, 'email' => $email, 'password' => Hash::make('old-password1'), 'email_verified_at' => now()]))->assignRole($role);
    }

    /** @return array<string, string[]> subject => addresses */
    private function sent(): array
    {
        $list = [];
        foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $by) {
            foreach ($by[StaffAlertMail::class] ?? [] as $n) {
                $list[$n['notification']->subject][] = $n['notifiable']->routes['mail'];
            }
        }

        return $list;
    }

    private function events(): array
    {
        return StaffAlert::orderBy('id')->pluck('event')->all();
    }

    public function test_every_address_hears_about_a_sign_up(): void
    {
        $this->choose([]);
        $this->post('/register/check', ['type' => 'individual', 'email' => 'thandi@home.test']);
        $this->post('/register', ['type' => 'individual', 'first_name' => 'Thandi', 'last_name' => 'Mokoena', 'email' => 'thandi@home.test', 'password' => 'Passw0rd1', 'password_confirmation' => 'Passw0rd1', 'terms' => '1'])->assertRedirect('/my-learning');

        $this->assertSame(['one@acpm.test', 'two@acpm.test'], $this->sent()['New sign-up: Thandi Mokoena'] ?? null);
        $this->assertSame('sent', StaffAlert::where('event', 'user_signup')->first()->status);
    }

    public function test_without_a_list_the_contact_address_is_used(): void
    {
        $this->assertSame(['admin@acpm.co.za'], app(StaffAlerts::class)->recipients('order_paid'));
    }

    public function test_addresses_per_event_group_and_role(): void
    {
        $this->user('boss@acpm.test', 'admin');
        $this->user('fac@acpm.test', 'facilitator');
        $this->choose(['all_admins' => true, 'groups' => ['sales' => ['Finance@acpm.test ']], 'events' => ['order_refunded' => ['mode' => 'now', 'emails' => ['refunds@acpm.test']]]]);
        $alerts = app(StaffAlerts::class);
        $this->assertSame(['one@acpm.test', 'two@acpm.test', 'boss@acpm.test'], $alerts->recipients('user_signup'));
        $this->assertSame(['finance@acpm.test'], $alerts->recipients('order_paid'));
        $this->assertSame(['refunds@acpm.test'], $alerts->recipients('order_refunded'));
        $this->assertContains('fac@acpm.test', $alerts->recipients('assignment_new'));
        $this->assertNotContains('fac@acpm.test', $alerts->recipients('user_signup'));
    }

    public function test_off_daily_and_the_summary(): void
    {
        $this->choose(['events' => ['user_deleted' => ['mode' => 'off'], 'user_email' => ['mode' => 'daily']]]);
        $alerts = app(StaffAlerts::class);
        $alerts->raise('user_deleted', 'Gone');
        $alerts->raise('user_email', 'Address changed', ['From a to b']);
        $alerts->raise('protection', 'Sam tried to copy', [], null, ['dedupe' => 'sam']);
        $alerts->raise('protection', 'Sam tried to copy', [], null, ['dedupe' => 'sam']);
        $alerts->flush();
        $this->assertSame(['user_email', 'protection'], $this->events());
        $this->assertSame([], $this->sent());

        $this->travelTo(today()->setTime(6, 30));
        $alerts->tick();
        $this->assertSame([], $this->sent());
        $this->travelTo(today()->setTime(7, 1));
        $alerts->tick();
        $this->assertSame(['Daily summary of the Training Hub: 2 updates' => ['one@acpm.test', 'two@acpm.test']], $this->sent());
        $alerts->tick(); // once a day
        $this->assertCount(1, $this->sent());
        $this->assertSame(2, StaffAlert::where('event', 'protection')->first()->times);
        $this->assertSame(0, StaffAlert::where('status', '!=', 'sent')->count());
    }

    public function test_many_at_once_become_one_email(): void
    {
        $this->choose([]);
        foreach (range(1, 8) as $i) {
            AlertHooks::raise('user_signup', 'New sign-up: Person '.$i);
        }
        app(StaffAlerts::class)->flush();
        $this->assertSame(['8 updates from the Training Hub'], array_keys($this->sent()));
    }

    public function test_a_failed_email_is_tried_again_and_never_breaks_the_page(): void
    {
        $this->choose([]);
        $fake = Notification::getFacadeRoot();
        Notification::swap(new class
        {
            public function sendNow($notifiable, $mail): void
            {
                $notifiable->routes['mail'] === 'two@acpm.test' && throw new \RuntimeException('mailbox unavailable');
            }
        });
        AlertHooks::raise('user_signup', 'New sign-up');
        app(StaffAlerts::class)->flush();
        $alert = StaffAlert::first();
        $this->assertSame(['failed', ['two@acpm.test'], 'mailbox unavailable'], [$alert->status, $alert->unsent, $alert->error]);

        Notification::swap($fake);
        $this->travel(10)->minutes();
        app(StaffAlerts::class)->tick();
        $this->assertSame(['New sign-up' => ['two@acpm.test']], $this->sent());
        $this->assertSame('sent', $alert->refresh()->status);
    }

    public function test_orders_tell_finance(): void
    {
        $this->choose(['groups' => ['sales' => ['finance@acpm.test']]]);
        $buyer = $this->user('buyer@home.test');
        $course = Course::create(['title' => 'Contracts', 'slug' => 'contracts', 'status' => 'published', 'access_mode' => 'buy', 'price_cents' => 50000, 'format' => 'online']);
        $product = Product::where('course_id', $course->id)->first() ?? Product::create(['name' => 'Contracts', 'slug' => 'contracts-p', 'type' => 'course', 'course_id' => $course->id, 'price_cents' => 50000, 'is_active' => true]);
        Setting::put('payment_gateways', ['eft']);
        $this->actingAs($buyer)->post(route('cart.add', $product));
        $this->actingAs($buyer)->post(route('checkout.place'), ['first_name' => 'Sam', 'last_name' => 'Person', 'email' => 'buyer@home.test', 'gateway' => 'eft', 'terms' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::firstOrFail();
        $sent = $this->sent();
        $this->assertSame(['finance@acpm.test'], $sent['EFT order '.$order->number.' for '.money($order->total_cents)] ?? null, json_encode($sent));
        $this->assertStringContainsString('Contracts', implode(' ', StaffAlert::where('event', 'order_eft')->first()->lines));

        // As from the admin panel
        $this->get('/'); // a web request
        app(OrderService::class)->markPaid($order);
        app(StaffAlerts::class)->flush();
        $this->assertSame(1, StaffAlert::where('event', 'order_paid')->count());
        $this->assertStringContainsString('/admin/orders/'.$order->number, StaffAlert::where('event', 'order_paid')->first()->url);
    }

    public function test_assignments_forms_and_companies(): void
    {
        Storage::fake('local');
        $this->choose([]);
        $this->user('fac@acpm.test', 'facilitator');
        $learner = $this->user('learner@home.test');
        $course = Course::create(['title' => 'Safety', 'slug' => 'safety', 'status' => 'published', 'access_mode' => 'open', 'format' => 'online']);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'Site plan', 'slug' => 'site-plan', 'status' => 'published', 'assignment_enabled' => true]);
        $this->actingAs($learner)->post(route('assignments.upload', $lesson), ['file' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf'), 'comment' => 'My plan'])->assertSessionHasNoErrors();
        $this->assertSame(1, Assignment::count());
        $this->assertContains('fac@acpm.test', $this->sent()['Assignment handed in: Site plan']);

        $form = FormDefinition::create(['name' => 'Contact', 'slug' => 'contact-x', 'is_active' => true, 'fields' => [['type' => 'email', 'name' => 'email', 'label' => 'Email', 'required' => true], ['type' => 'textarea', 'name' => 'message', 'label' => 'Message']], 'notify_emails' => ['one@acpm.test']]);
        Mail::fake();
        $this->post(route('forms.submit', $form), ['email' => 'visitor@home.test', 'message' => 'Hello'])->assertSessionHasNoErrors();
        $this->assertSame(['two@acpm.test'], $this->sent()['Website form: Contact']); // one@ gets the form's own email
        $this->assertSame('visitor@home.test', StaffAlert::where('event', 'form')->first()->reply_to);

        app(CompanyService::class)->open($learner, ['name' => 'Build Co']);
        app(CompanyService::class)->open($this->user('b@home.test'), ['name' => 'Build Co (Pty) Ltd']);
        $this->assertSame(2, StaffAlert::where('event', 'company_new')->count());
        $this->assertStringContainsString('waiting', implode(' ', StaffAlert::where('event', 'company_new')->latest('id')->first()->lines));
    }

    public function test_security_and_system_events(): void
    {
        $this->choose([]);
        $admin = $this->user('boss@acpm.test', 'admin', 'Boss Person');
        foreach (range(1, 6) as $i) {
            $this->post('/login', ['email' => 'boss@acpm.test', 'password' => 'wrong-'.$i]);
        }
        $this->assertSame(1, StaffAlert::where('event', 'login_failed')->count());

        $this->actingAs($admin);
        $person = $this->user('p@home.test');
        Livewire::test(EditUser::class, ['record' => $person->getRouteKey()])
            ->fillForm(['roles' => [Role::findByName('admin')->id]])->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('Given: admin', implode(' ', StaffAlert::where('event', 'role_changed')->firstOrFail()->lines));

        event(new BackupHasFailed(new \Exception('disk full')));
        $this->assertStringContainsString('disk full', implode(' ', StaffAlert::where('event', 'backup_failed')->first()->lines));
        $this->assertSame([], array_merge(...array_values(config('backup.notifications.notifications'))));

        report(new \RuntimeException('secret person@home.test'));
        report(new \RuntimeException('secret person@home.test'));
        $error = StaffAlert::where('event', 'site_error')->get();
        $this->assertNotEmpty($error);
        $this->assertStringNotContainsString('person@home.test', $error->toJson());

        (new IssueCertificate(999))->failed(null);
        $this->assertSame(1, StaffAlert::where('event', 'certificate_failed')->count());

        Setting::put('scheduler_seen_at', now()->subHours(3)->toIso8601String());
        app(StaffAlertChecks::class)->watch();
        app(StaffAlertChecks::class)->watch();
        $this->assertSame(1, StaffAlert::where('event', 'cron_stopped')->count());
    }

    public function test_the_admin_page_saves_and_is_for_admins_only(): void
    {
        $this->actingAs($this->user('editor@acpm.test', 'editor'))->get('/admin/notifications')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->user('boss@acpm.test', 'admin'));
        $this->get('/admin/notifications')->assertOk()->assertSee('Main list')->assertSee('New sign-up');
        $this->get('/admin/notification-history')->assertOk();

        Livewire::test(StaffNotifications::class)->assertFormSet(['emails' => ['admin@acpm.co.za']])
            ->fillForm(['emails' => ['not an address']])->call('save')->assertHasErrors();
        Livewire::test(StaffNotifications::class)
            ->fillForm(['emails' => ['a@acpm.test', 'b@acpm.test'], 'digest_time' => '16:30', 'groups' => ['sales' => ['money@acpm.test']], 'events' => ['user_signup' => ['mode' => 'daily', 'emails' => ['c@acpm.test']]]])
            ->call('save')->assertHasNoErrors();
        $alerts = app(StaffAlerts::class);
        $this->assertSame(['a@acpm.test', 'b@acpm.test'], $alerts->recipients('company_new'));
        $this->assertSame(['c@acpm.test'], $alerts->recipients('user_signup'));
        $this->assertSame('daily', $alerts->mode('user_signup'));
        $this->assertSame('16:30', $alerts->settings()['digest_time']);
        // The previous list hears that it was changed, and only what really changed is named
        $change = StaffAlert::where('event', 'settings_changed')->firstOrFail();
        $this->assertSame(['admin@acpm.co.za'], $change->recipients);
        $this->assertSame('Changed: main list, time of the daily summary, addresses per group, choices per event.', $change->lines[0]);

        Livewire::test(ListStaffAlerts::class)->assertCanSeeTableRecords([$change]);
        Livewire::test(StaffNotifications::class)->callAction('test');
        $this->assertSame(['a@acpm.test', 'b@acpm.test'], $this->sent()['Test message from the Training Hub']);
    }

    public function test_text_from_visitors_stays_plain_in_the_email(): void
    {
        $mail = (new StaffAlertMail('New sign-up: [Click](http://evil.test)', [['title' => 'x', 'lines' => ["Name: <b>Bob</b> & Co's **bold**\nPhone: 012"], 'url' => url('/admin')]]))->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();
        $this->assertStringNotContainsString('href="http://evil.test"', $html);
        $this->assertStringNotContainsString('<b>Bob</b>', $html);
        $this->assertStringNotContainsString('<strong>bold', $html);
        $this->assertStringContainsString('Co&#039;s', str_replace(['&#39;', "Co's"], ['&#039;', 'Co&#039;s'], $html));
    }

    public function test_every_event_is_complete(): void
    {
        $seen = [];
        foreach (AlertEvents::GROUPS as [$label, $events]) {
            foreach ($events as $key => $e) {
                $this->assertCount(3, $e, $key);
                $this->assertArrayHasKey($e[1], AlertEvents::MODES, $key);
                $this->assertNotContains($key, $seen);
                $seen[] = $key;
            }
        }
        // Everything that can be chosen is really raised somewhere, and the other way round
        $code = collect(array_merge(glob(app_path('*/*.php')), glob(app_path('*/*/*.php')), glob(app_path('*/*/*/*.php'))))
            ->reject(fn ($f) => str_ends_with($f, 'AlertEvents.php'))->map(fn ($f) => file_get_contents($f))->implode('');
        foreach ($seen as $key) {
            $this->assertStringContainsString("'".$key."'", $code, $key.' is never raised');
        }
    }
}
