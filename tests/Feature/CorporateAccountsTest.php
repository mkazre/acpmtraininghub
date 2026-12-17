<?php

namespace Tests\Feature;

use App\Filament\Resources\AccessGrants\Pages\ManageAccessGrants;
use App\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\RelationManagers\BatchesRelationManager;
use App\Mail\CampaignMail;
use App\Models\AccessGrant;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrolment;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Services\AccessService;
use App\Services\Commerce\OrderService;
use App\Services\CompanyService;
use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpSync;
use App\Services\KnownPerson;
use App\Services\MarketingConsent;
use App\Support\LeadImport;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CorporateAccountsTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['first_name' => 'Thandi', 'last_name' => 'Mokoena', 'password' => 'Passw0rd1', 'password_confirmation' => 'Passw0rd1', 'terms' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner', 'editor', 'facilitator', 'group_leader'] as $role) {
            Role::findOrCreate($role);
        }
        Setting::put('single_session', false); // every test request starts a new session
        Notification::fake();
        Http::preventStrayRequests();
    }

    private function user(string $email, string $role = 'learner', bool $verified = true): User
    {
        return tap(User::create(['name' => 'Sam Person', 'email' => $email, 'password' => Hash::make('old-password1'), 'email_verified_at' => $verified ? now() : null]))->assignRole($role);
    }

    private function course(string $title, array $extra = []): Course
    {
        return Course::create($extra + ['title' => $title, 'slug' => str($title)->slug(), 'status' => 'published', 'access_mode' => 'buy', 'price_cents' => 50000, 'format' => 'online']);
    }

    /** @return array{Company, User, CompanyMember, User} */
    private function company(int $tokens = 3, array $rules = []): array
    {
        $boss = $this->user('boss@build.co.za');
        $company = app(CompanyService::class)->open($boss, ['name' => 'Build Co (Pty) Ltd']);
        $company->batches()->create(['quantity' => $tokens] + $rules);
        $staff = $this->user('staff@build.co.za');
        $member = $company->members()->create(['user_id' => $staff->id, 'email' => $staff->email, 'status' => 'active']);

        return [$company, $boss, $member, $staff];
    }

    private function mailTo(string $email, string $type): ?LmsNotification
    {
        $found = null;
        Notification::assertSentTo(new AnonymousNotifiable, LmsNotification::class, function ($n, $channels, $to) use ($email, $type, &$found) {
            return $n->type === $type && $to->routes['mail'] === $email ? (bool) ($found = $n) : false;
        });

        return $found;
    }

    public function test_individual_signs_up_after_the_email_check(): void
    {
        $this->get('/register')->assertOk()->assertSee('Individual')->assertSee('Corporate');
        $this->post('/register/check', ['type' => 'individual', 'email' => 'New@Person.co.za'])->assertRedirect('/register/details');
        $this->get('/register/details')->assertOk()->assertSee('new@person.co.za');
        $this->post('/register', $this->form + ['type' => 'individual', 'email' => 'new@person.co.za'])->assertRedirect('/my-learning');
        $this->assertAuthenticated();
        $this->get('/my-learning')->assertOk();
        $this->get('/my-learning/company')->assertOk()->assertSee('Join your company');
    }

    public function test_known_people_are_offered_their_record_without_revealing_it(): void
    {
        GlueUpMember::create(['member_id' => 1, 'email' => 'member@acpm.test', 'first_name' => 'Lerato', 'last_name' => 'Khumalo', 'membership_type' => 'Fellow', 'is_active' => true]);
        Setting::put('glueup_sync_members', true);
        $this->post('/register/check', ['type' => 'individual', 'email' => 'member@acpm.test'])->assertRedirect('/register/found');
        $this->get('/register/found')->assertOk()->assertDontSee('Lerato')->assertDontSee('Fellow');
        // Skipping the first step does not help
        $this->post('/register', $this->form + ['type' => 'individual', 'email' => 'member@acpm.test'])->assertRedirect('/register/found');
        $this->assertGuest();

        $this->post('/register/found');
        $link = $this->mailTo('member@acpm.test', 'account_link')->data['action'][1];
        $this->get($link)->assertOk()->assertSee('Lerato')->assertSee('Fellow')->assertSee('Active');
        $this->post($link, $this->form)->assertRedirect('/my-learning');
        $user = User::firstWhere('email', 'member@acpm.test');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->is_member && $user->hasVerifiedEmail());
        $this->assertSame('active', $user->membership_status);

        auth()->logout();
        $this->get($link)->assertStatus(410); // used once
        $this->post($link, ['password' => 'Another1pass', 'password_confirmation' => 'Another1pass'] + $this->form)->assertRedirect('/register');
        $this->assertTrue(Hash::check('Passw0rd1', $user->fresh()->password));
    }

    public function test_claim_links_expire_and_cannot_be_forged(): void
    {
        $this->user('a@b.test');
        $link = app(KnownPerson::class)->claimUrl('a@b.test');
        $this->get($link.'x')->assertStatus(410);
        $this->travel(61)->minutes();
        $this->get($link)->assertStatus(410);
    }

    public function test_company_signup_shows_similar_names_before_opening_a_second_account(): void
    {
        Company::create(['name' => 'Murray & Roberts Ltd', 'contact_email' => 'secret@mr.test']);
        Company::create(['name' => 'Hidden Murray Works', 'is_listed' => false]);
        $json = $this->getJson('/companies/search?q=murray and rob')->assertOk();
        $this->assertSame([['id' => 1, 'name' => 'Murray & Roberts Ltd']], $json->json());
        $this->assertSame([], $this->getJson('/companies/search?q=mu')->json());

        $data = $this->form + ['type' => 'corporate', 'email' => 'jo@mr.test', 'company_name' => 'Murray and Roberts (Pty) Ltd', 'authorised' => '1'];
        $this->post('/register', $data)->assertRedirect('/register/details');
        $this->get('/register/details')->assertSee('Is your company already here?')->assertSee('Murray &amp; Roberts Ltd', false)->assertDontSee('secret@mr.test');
        $this->assertGuest();

        // Insisting on a new one is possible, but ACPM looks at it first
        $this->post('/register', $data + ['company_choice' => 'new'])->assertRedirect('/my-learning/company');
        $company = Company::latest('id')->first();
        $this->assertSame('pending', $company->status);
        $this->actingAs($company->contact)->get('/my-learning/company')->assertOk()->assertSee('ACPM is checking');
        $company->contact->markEmailAsVerified();
        $this->post("/my-learning/company/$company->id/staff", ['emails' => 'x@y.test'])->assertForbidden();
    }

    public function test_joining_a_company_needs_approval_from_its_main_contact(): void
    {
        [$company] = $this->company();
        $this->post('/register', $this->form + ['type' => 'individual', 'email' => 'new@build.co.za', 'company_id' => $company->id])->assertRedirect('/my-learning');
        $user = User::firstWhere('email', 'new@build.co.za');
        Notification::assertSentTo($user, VerifyEmail::class);
        $member = $company->members()->firstWhere('email', 'new@build.co.za');
        $this->assertSame('requested', $member->status);
        $this->assertNull($member->notified_at); // nothing is sent until the address is confirmed
        app(CompanyService::class)->decide($member, true, 'x');
        $this->assertSame('requested', $member->fresh()->status);

        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
        $link = $this->mailTo('boss@build.co.za', 'company_request')->data['action'][1];
        auth()->logout();
        $this->get(strtok($link, '?'))->assertForbidden();
        $this->get($link)->assertOk()->assertSee('new@build.co.za');
        $this->assertSame('requested', $member->fresh()->status); // opening the link changes nothing
        $this->post($link, ['answer' => 'approve'])->assertRedirect();
        $this->assertSame('active', $member->fresh()->status);
    }

    public function test_tokens_open_one_programme_each_and_never_run_negative(): void
    {
        [$company, $boss, $member, $staff] = $this->company(2);
        [$a, $b, $c] = [$this->course('A'), $this->course('B'), $this->course('C')];
        $url = "/my-learning/company/$company->id/tokens";
        $this->actingAs($boss)->get('/my-learning/company')->assertOk()->assertSee('Give tokens to the people you ticked');
        $this->post($url, ['members' => [$member->id], 'mode' => 'course', 'course_id' => $a->id])->assertSessionHas('success');
        $this->assertTrue($staff->enrolments()->where('course_id', $a->id)->where('source', 'company')->exists());
        $this->post($url, ['members' => [$member->id], 'mode' => 'course', 'course_id' => $a->id])->assertSessionHas('warning'); // already has it, no token used
        $this->assertSame(1, $company->tokenSummary()['available']);

        $this->post($url, ['members' => [$member->id], 'mode' => 'any', 'batch_id' => $company->batches()->first()->id, 'quantity' => 2])->assertSessionHas('warning');
        $this->post($url, ['members' => [$member->id], 'mode' => 'any', 'batch_id' => $company->batches()->first()->id, 'quantity' => 1])->assertSessionHas('success');
        $this->assertSame(0, $company->tokenSummary()['available']);

        $this->actingAs($staff)->get('/my-learning/access')->assertOk()->assertSee('Any 1 programme');
        $this->get('/courses/b')->assertOk()->assertSee('Paid for by Build Co');
        $this->post('/courses/b/start')->assertSessionHas('success');
        $this->post('/courses/c/start')->assertSessionHas('error');
        $this->assertFalse($staff->enrolments()->where('course_id', $c->id)->exists());

        // B was not begun, so taking it back frees the token; A is kept once begun
        $grant = AccessGrant::where('scope', 'all')->first();
        $this->actingAs($boss)->delete("$url/$grant->id")->assertSessionHas('success');
        $this->assertFalse($staff->enrolments()->where('course_id', $b->id)->exists());
        $this->assertSame(1, $company->tokenSummary()['available']);
        $enrolment = $staff->enrolments()->first();
        $enrolment->update(['completed_at' => now()]);
        $this->post("/my-learning/company/$company->id/staff/$member->id", ['action' => 'remove']);
        $this->assertModelExists($enrolment);
        $this->assertSame(1, $company->tokenSummary()['available']);
        $this->get("/my-learning/company/$company->id/export")->assertOk();
    }

    public function test_outsiders_cannot_touch_a_company(): void
    {
        [$company, , $member, $staff] = $this->company();
        $this->course('A');
        foreach ([$staff, $this->user('stranger@x.test')] as $user) {
            $this->actingAs($user);
            $this->post("/my-learning/company/$company->id/tokens", ['members' => [$member->id], 'mode' => 'course', 'course_id' => 1])->assertNotFound();
            $this->post("/my-learning/company/$company->id/staff/$member->id", ['action' => 'manager'])->assertNotFound();
            $this->get("/my-learning/company/$company->id/export")->assertNotFound();
        }
        $member->update(['can_manage' => true]);
        $this->actingAs($staff)->get("/my-learning/company/$company->id/export")->assertOk();
    }

    public function test_invited_person_gets_the_chosen_programme_only_after_proving_the_address(): void
    {
        [$company, $boss] = $this->company();
        $course = $this->course('A');
        $squatter = $this->user('invitee@build.co.za', 'learner', false); // somebody else registered this address, unproven
        $this->actingAs($boss)->post("/my-learning/company/$company->id/staff", ['emails' => "invitee@build.co.za, Ann, Lee\nnot-an-email"])->assertSessionHas('warning');
        $member = $company->members()->firstWhere('email', 'invitee@build.co.za');
        $this->post("/my-learning/company/$company->id/tokens", ['members' => [$member->id], 'mode' => 'course', 'course_id' => $course->id])->assertSessionHas('success');
        $this->actingAs($squatter)->post('/courses/a/start')->assertSessionHas('error');
        $this->assertSame(0, $squatter->enrolments()->count());

        auth()->logout();
        $link = $this->mailTo('invitee@build.co.za', 'company_request')->data['action'][1];
        $this->get($link)->assertOk()->assertSee('accept the invitation');
        $this->post($link, $this->form)->assertRedirect();
        $this->assertSame('active', $member->fresh()->status);
        $this->assertTrue($squatter->enrolments()->where('course_id', $course->id)->exists());
        $this->assertFalse(Hash::check('old-password1', $squatter->fresh()->password));
    }

    public function test_every_kind_of_admin_access(): void
    {
        $svc = app(AccessService::class);
        [$x, $y] = [CourseCategory::create(['name' => 'X', 'slug' => 'x']), CourseCategory::create(['name' => 'Y', 'slug' => 'y'])];
        $x1 = $this->course('X1', ['category_id' => $x->id]);
        $x2 = $this->course('X2', ['category_id' => $x->id, 'access_mode' => 'closed', 'price_cents' => 0]);
        $y1 = $this->course('Y1', ['category_id' => $y->id]);
        $bundle = $this->course('Bundle', ['category_id' => $y->id, 'format' => 'bundle']);
        $give = function (array $data) use ($svc) {
            $user = $this->user(uniqid().'@x.test');

            return [$user, $svc->give($user, $data)];
        };
        $covers = fn (User $u) => collect([$x1, $x2, $y1, $bundle])->filter(fn ($c) => $svc->grantFor($u, $c))->pluck('title')->all();

        [$u] = $give(['access' => 'courses_all', 'course_ids' => [$x1->id, $y1->id], 'access_until' => '2030-01-31']);
        $this->assertSame(2, $u->enrolments()->count());
        $this->assertSame('2030-01-31', $u->enrolments()->first()->expires_at->toDateString());
        [$u] = $give(['access' => 'all']);
        $this->assertSame(['X1', 'X2', 'Y1', 'Bundle'], $covers($u));
        [$u] = $give(['access' => 'all', 'include_closed' => false]);
        $this->assertSame(['X1', 'Y1', 'Bundle'], $covers($u));
        [$u] = $give(['access' => 'any_n', 'quantity' => 5]);
        $this->assertSame(['X1', 'X2', 'Y1'], $covers($u));
        [$u] = $give(['access' => 'category_all', 'category_ids' => [$x->id]]);
        $this->assertSame(['X1', 'X2'], $covers($u));
        $this->course('X3', ['category_id' => $x->id]);
        $this->assertNotNull($svc->grantFor($u, Course::firstWhere('slug', 'x3'))); // added later
        [$u, $grant] = $give(['access' => 'category_n', 'category_ids' => [$x->id], 'quantity' => 1]);
        $svc->start($u, $x1, $grant);
        $this->assertSame([], $covers($u));
        $u->enrolments()->first()->delete();
        $this->assertSame(['X1', 'X2'], $covers($u)); // unenrolling gives the choice back
        [$u, $grant] = $give(['access' => 'courses_n', 'course_ids' => [$x1->id, $y1->id, $bundle->id], 'quantity' => 2]);
        $this->assertSame(['X1', 'Y1', 'Bundle'], $covers($u));
        $this->assertSame('Any 2 programmes from a list of 3 programmes', $grant->summary);
        [$u] = $give(['access' => 'any_n', 'quantity' => 5, 'use_by' => now()->subDay()->toDateString()]);
        $this->assertSame([], $covers($u));
    }

    public function test_admin_screens_work_and_customers_cannot_open_the_admin(): void
    {
        [$company, $boss] = $this->company();
        $this->course('A');
        $person = $this->user('p@x.test');
        $boss->assignRole('group_leader');
        $this->actingAs($boss)->get('/admin')->assertForbidden();

        $this->actingAs($this->user('editor@x.test', 'editor'))->get('/admin/corporate-accounts')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->user('admin@x.test', 'admin'));
        foreach (['corporate-accounts', 'corporate-accounts/create', "corporate-accounts/$company->id/edit", 'programme-access', 'acpm-members', 'leads', 'campaigns', 'enrolments', 'users', "users/$person->id/edit", 'products/create', 'glue-up'] as $path) {
            $this->get('/admin/'.$path)->assertOk();
        }
        Livewire::test(ManageAccessGrants::class)->callAction('giveAccess', ['users' => [$person->id], 'access' => 'any_n', 'quantity' => 4])->assertHasNoActionErrors();
        $this->assertSame('Any 4 programmes', $person->accessGrants()->first()->summary);
        Livewire::test(ManageAccessGrants::class)->callAction('giveAccess', ['users' => [$person->id], 'access' => 'courses_n', 'quantity' => 2, 'course_ids' => [1]])->assertHasActionErrors();
        Livewire::test(BatchesRelationManager::class, ['ownerRecord' => $company, 'pageClass' => EditCompany::class])
            ->callTableAction('add', data: ['quantity' => 10, 'scope' => 'all'])->assertHasNoTableActionErrors();
        $this->assertSame(13, $company->tokenSummary()['available']);
    }

    public function test_buying_and_refunding_a_token_pack(): void
    {
        $buyer = $this->user('buyer@new.co.za');
        $product = Product::create(['type' => 'tokens', 'name' => '10 tokens', 'slug' => 'ten', 'price_cents' => 100000, 'token_rules' => ['tokens' => 10, 'scope' => 'all', 'valid_months' => 12]]);
        $order = Order::create(['user_id' => $buyer->id, 'number' => 'T-1', 'subtotal_cents' => 200000, 'vat_cents' => 0, 'total_cents' => 200000, 'billing' => ['company' => 'New Co']]);
        $order->items()->create(['product_id' => $product->id, 'name' => '10 tokens', 'quantity' => 2, 'unit_price_cents' => 100000, 'total_cents' => 200000]);
        $orders = app(OrderService::class);
        $orders->markPaid($order);
        $orders->markPaid($order->fresh());
        $company = Company::firstWhere('name', 'New Co');
        $this->assertSame(20, $company->tokenSummary()['available']);
        $this->assertFalse($buyer->hasRole('group_leader'));
        $orders->refund($order->fresh(), 200000, null, true);
        $this->assertSame(0, $company->tokenSummary()['available']);
    }

    public function test_glue_up_companies_are_copied_and_linked(): void
    {
        GlueUpClient::storePrivateKey('secret');
        foreach (['glueup_public_key' => 'acpm', 'glueup_organization_id' => '4486'] as $k => $v) {
            Setting::put($k, $v);
        }
        $admin = $this->user('ivy@big.co.za');
        $squatter = app(CompanyService::class)->open($this->user('other@x.test'), ['name' => 'Big Co']);
        $row = ['id' => 39355, 'membershipId' => 16875, 'membershipType' => ['title' => 'Corporate Gold'], 'startDate' => 1563120001000, 'name' => 'Big Co',
            'adminContact' => ['givenName' => 'Ivy', 'familyName' => 'L', 'emailAddress' => ['value' => 'Ivy@big.co.za']],
            'members' => [['id' => 1, 'emailAddress' => ['value' => 'worker@big.co.za'], 'givenName' => 'Wo', 'familyName' => 'Rker']]];
        $page = fn (array $rows) => ['errors' => [], 'metadata' => ['pagination' => ['total' => count($rows)]], 'value' => $rows];
        Http::fakeSequence()->push($page([$row]))->push($page([$row]))->push($page([['id' => 2, 'name' => 'Else']]));

        $this->assertSame(['total' => 1, 'people' => 1], app(GlueUpSync::class)->companies());
        app(GlueUpSync::class)->companies();
        $company = Company::firstWhere('glueup_id', 39355);
        $this->assertNotSame($squatter->id, $company->id); // a look-alike does not inherit the membership
        $this->assertTrue($company->contact->is($admin));
        $this->assertSame('active', $company->membership_status);
        $this->assertSame('listed', $company->members()->firstWhere('email', 'worker@big.co.za')->status);
        $this->assertTrue(app(KnownPerson::class)->exists('worker@big.co.za'));

        $this->travel(1)->hours();
        app(GlueUpSync::class)->companies();
        $this->travel(32)->days(); // the grace period
        app(\App\Services\Memberships::class)->refresh();
        $this->assertSame('lapsed', $company->fresh()->membership_status);

        app(CompanyService::class)->merge($company->fresh(), $squatter);
        $this->assertSame(39355, (int) $squatter->fresh()->glueup_id);
        $this->assertModelMissing($company);
    }

    public function test_leads_are_only_mailed_with_consent(): void
    {
        $this->user('learner@x.test');
        $file = tempnam(sys_get_temp_dir(), 'lead');
        file_put_contents($file, "\xEF\xBB\xBFFirst Name;Last Name;Email;Company\nAnn;Lee;ann@lead.test;A Co\nBob;;BOB@lead.test;\nX;Y;learner@x.test;\nbad;;nope;\n");
        $this->assertSame(['added' => 2, 'updated' => 0, 'skipped' => 2], LeadImport::run($file, false, null));
        $consent = app(MarketingConsent::class);
        [$ann, $bob] = [Lead::firstWhere('email', 'ann@lead.test'), Lead::firstWhere('email', 'bob@lead.test')];
        $this->assertTrue($consent->ask($ann));
        $this->assertFalse($consent->ask($ann->fresh()));

        $campaign = Campaign::create(['subject' => 'S', 'heading' => 'H', 'body' => "One\n\nTwo <b>x</b>", 'audiences' => ['leads', 'learners']]);
        $this->assertCount(0, $campaign->audience());
        $yes = $this->mailTo('ann@lead.test', 'consent_request')->data['action'][1];
        $this->get($yes)->assertOk();
        $this->assertSame('unknown', $ann->fresh()->consent);
        $this->post($yes)->assertRedirect();
        $this->assertSame('yes', $ann->fresh()->consent);
        $this->assertSame(['ann@lead.test'], $campaign->audience()->keys()->all());

        $this->actingAs($this->user('admin@x.test', 'admin'));
        Livewire::test(ManageCampaigns::class)->callTableAction('send', $campaign);
        $this->assertSame('draft', $campaign->fresh()->status); // no cron job, so nothing starts
        Setting::put('scheduler_seen_at', now()->toIso8601String());
        Livewire::test(ManageCampaigns::class)->callTableAction('send', $campaign);
        $this->assertSame(1, $campaign->recipients()->where('status', 'queued')->count());
        $recipient = $campaign->recipients()->first();
        $html = (new \App\Mail\CampaignMail($campaign->fresh(), 'ann@lead.test', 'Ann'))->render();
        $this->assertStringContainsString('Unsubscribe', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);

        // Unsubscribing while the email waits in the queue stops it, and a new import does not undo it
        auth()->logout();
        $this->post(MarketingConsent::url('ann@lead.test', 'no'), ['List-Unsubscribe' => 'One-Click'])->assertOk();
        Mail::fake();
        $this->artisan('acpm:send-campaigns');
        Mail::assertNothingSent();
        $this->assertSame('skipped', $recipient->fresh()->status);
        LeadImport::run($file, true, 'form');
        $this->assertSame('no', $ann->fresh()->consent);
        $this->assertSame('yes', $bob->fresh()->consent);
        unlink($file);
    }

    public function test_admin_sets_token_prices(): void
    {
        $this->actingAs($this->user('editor@x.test', 'editor'))->get('/admin/token-prices')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->user('admin3@x.test', 'admin'));
        $page = \App\Filament\Resources\TokenPrices\Pages\ManageTokenPrices::class;
        Livewire::test($page)->callAction('create', ['name' => 'Free', 'token_rules' => ['tokens' => 1, 'scope' => 'all'], 'price_cents' => '0'])->assertHasActionErrors(['price_cents']);
        Livewire::test($page)->callAction('create', ['name' => 'Single token', 'token_rules' => ['tokens' => 1, 'scope' => 'all'], 'price_cents' => '950.50', 'is_active' => true])->assertHasNoActionErrors();
        $product = Product::where('type', 'tokens')->sole();
        $this->assertSame(95050, $product->price_cents);
        Livewire::test($page)->callTableAction('edit', $product, ['price_cents' => '1000'])->assertHasNoTableActionErrors();
        $this->assertSame(100000, $product->fresh()->price_cents);
        $this->assertEquals(1, $product->fresh()->token_rules['tokens']);

        [, $boss] = $this->company();
        $this->flushSession();
        $this->actingAs($boss)->get('/my-learning/company')->assertOk();
        $this->post(route('cart.add', $product), ['quantity' => 7]);
        $this->get('/cart')->assertOk()->assertSee('7 tokens for your corporate account')->assertSee('7 000');
    }

    public function test_campaigns_stay_under_the_hourly_limit(): void
    {
        Mail::fake();
        $campaign = Campaign::create(['subject' => 'S', 'heading' => 'H', 'body' => 'B', 'audiences' => ['leads'], 'per_hour' => 120, 'status' => 'sending', 'sent_at' => now()]);
        foreach (range(1, 130) as $i) {
            Lead::create(['email' => "l$i@lead.test", 'consent' => 'yes']);
            $campaign->recipients()->create(['email' => "l$i@lead.test"]);
        }
        $this->artisan('acpm:send-campaigns');
        Mail::assertSent(CampaignMail::class, 2);
        foreach (range(1, 70) as $run) {
            $this->artisan('acpm:send-campaigns');
        }
        Mail::assertSent(CampaignMail::class, 120);
        $this->travel(61)->minutes();
        foreach (range(1, 6) as $run) {
            $this->artisan('acpm:send-campaigns');
        }
        Mail::assertSent(CampaignMail::class, 130);
        $this->assertSame(130, $campaign->recipients()->where('status', 'sent')->count());

        // Asking for permission uses the same small batches, and asks each person once
        $this->actingAs($this->user('admin2@x.test', 'admin'));
        $new = collect(range(1, 6))->map(fn ($i) => Lead::create(['email' => "n$i@lead.test"]));
        Setting::put('scheduler_seen_at', now()->toIso8601String());
        Livewire::test(\App\Filament\Resources\Leads\Pages\ManageLeads::class)->callTableBulkAction('ask', $new);
        $this->assertSame(6, Lead::where('ask_queued', true)->count());
        $this->travel(61)->minutes();
        $this->artisan('acpm:send-campaigns');
        $this->assertSame(2, Lead::where('ask_queued', true)->count());
        $this->artisan('acpm:send-campaigns');
        $this->artisan('acpm:send-campaigns');
        Notification::assertSentTimes(LmsNotification::class, 6);
    }
}
