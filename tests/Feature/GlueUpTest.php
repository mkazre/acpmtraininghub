<?php

namespace Tests\Feature;

use App\Filament\Pages\GlueUp;
use App\Models\GlueUpEvent;
use App\Models\GlueUpMember;
use App\Models\Setting;
use App\Models\User;
use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GlueUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner', 'editor', 'facilitator', 'group_leader'] as $role) {
            Role::findOrCreate($role);
        }
        Http::preventStrayRequests();
    }

    private function connect(array $settings = []): void
    {
        GlueUpClient::storePrivateKey('secret');
        foreach ($settings + ['glueup_public_key' => 'acpm', 'glueup_organization_id' => '4486'] as $key => $value) {
            Setting::put($key, $value);
        }
    }

    private function user(string $email, array $extra = []): User
    {
        $user = User::create(['name' => 'Test Person', 'email' => $email, 'password' => Hash::make('old-password')] + $extra);

        return tap($user)->assignRole('learner');
    }

    private function member(int $id, string $email): array
    {
        return ['membership' => ['id' => $id + 100, 'membershipType' => ['title' => 'Full Member'], 'startDate' => 1563638401000],
            'individualMember' => ['id' => $id, 'emailAddress' => ['value' => $email], 'givenName' => 'Thandi', 'familyName' => 'M', 'companyName' => 'Build Co']];
    }

    private function page(array $rows): array
    {
        return ['warnings' => [], 'errors' => [], 'metadata' => ['pagination' => ['total' => count($rows)]], 'value' => $rows];
    }

    private function fakeSignIn(array $person = []): void
    {
        Http::fake([
            '*/user/session' => Http::response(['value' => ['token' => 'glue-token']]),
            '*/user/snapshot/en' => Http::response(['value' => ['user' => $person + ['email' => ['value' => 'Member@Test.com'], 'givenName' => 'Thandi', 'familyName' => 'M', 'verified' => true]]]),
            '*/user/redirect/token*' => Http::response(['value' => ['redirect' => 'https://eb-service.glueup.com?token=abc']]),
        ]);
    }

    public function test_requests_are_signed_the_way_glue_up_documents(): void
    {
        $this->connect();
        $this->assertSame('v=1.0;k=acpm;ts=1382312423124;d='.hash_hmac('sha256', 'POSTacpm1.01382312423124', 'secret'),
            app(GlueUpClient::class)->authHeader('post', 1382312423124));
        $this->assertStringNotContainsString('secret', json_encode(Setting::pluck('value', 'key')));
    }

    public function test_everything_is_off_until_connected(): void
    {
        $this->get('/events')->assertNotFound();
        $this->get('/login/glue-up')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee('Glue Up');
        $this->get('/membership/renew')->assertRedirect(config('services.glueup.renewal_url'));
        $this->artisan('acpm:glueup-sync')->assertSuccessful();
    }

    public function test_events_are_listed_with_their_own_clock_time_and_removed_when_unpublished(): void
    {
        $this->travelTo('2027-01-10');
        $this->connect(['glueup_sync_events' => true]);
        $row = ['id' => 202656, 'title' => 'Summit &amp; Expo', 'startDateTime' => strtotime('2027-03-01 09:00 +08:00') * 1000, 'endDateTime' => strtotime('2027-03-01 16:00 +08:00') * 1000, 'venueInfo' => ['name' => 'CSIR', 'cityName' => 'Pretoria']];
        Http::fakeSequence()->push($this->page([$row]))->push(['errors' => [['code' => 1, 'messages' => ['Down']]]], 500)->push($this->page([]));

        app(GlueUpSync::class)->run();
        $this->get('/events')->assertOk()->assertSee('Summit &amp; Expo', false)->assertSee('Monday, 09:00')->assertSee('CSIR, Pretoria');
        $this->get('/events/202656/register')->assertRedirect('https://acpm.glueup.com/event/summit-expo-202656/');

        $this->travel(1)->hours();
        $this->assertSame(['Events: Down'], app(GlueUpSync::class)->run()['errors']);
        $this->assertTrue(GlueUpEvent::first()->is_active, 'a failed update must not hide events');

        $this->travel(1)->hours();
        app(GlueUpSync::class)->run();
        $this->get('/events')->assertDontSee('Summit');
        $this->get('/events/202656/register')->assertNotFound();
    }

    public function test_only_verified_learners_become_members_and_they_lapse_after_the_grace_period(): void
    {
        $this->connect(['glueup_sync_members' => true]);
        $yes = $this->user('member@test.com', ['email_verified_at' => now(), 'company' => 'Own Co']);
        $unverified = $this->user('second@test.com');
        $manual = $this->user('manual@test.com', ['email_verified_at' => now(), 'is_member' => true]);
        Http::fakeSequence()->push($this->page([$this->member(1, 'Member@Test.com'), $this->member(2, 'second@test.com')]))
            ->push($this->page([]))->push($this->page([$this->member(2, 'second@test.com')]))->push($this->page([$this->member(2, 'second@test.com')]));

        $this->assertSame(['total' => 2, 'linked' => 1, 'new' => 2, 'converted' => 0], app(GlueUpSync::class)->members());
        $this->assertTrue($yes->refresh()->is_member);
        $this->assertSame(['Full Member', 'Own Co', 'active'], [$yes->membership_grade, $yes->company, $yes->membership_status]);
        $this->assertFalse($unverified->refresh()->is_member);

        $this->travel(1)->hours();
        app(GlueUpSync::class)->members();
        $this->assertSame(2, GlueUpMember::where('is_active', true)->count(), 'an empty answer must not lapse everybody');

        app(GlueUpSync::class)->members();
        $this->assertTrue($yes->refresh()->is_member, 'kept during the grace period');

        $this->travel(32)->days();
        app(GlueUpSync::class)->members();
        $this->assertFalse($yes->refresh()->is_member);
        $this->assertTrue($manual->refresh()->is_member, 'members set by hand are left alone');
    }

    public function test_long_lists_are_read_page_by_page(): void
    {
        $this->connect();
        $rows = array_map(fn ($i) => $this->member($i, "m$i@test.com"), range(1, 130));
        Http::fake(fn ($request) => Http::response(['value' => array_slice($rows, $request['offset'], $request['limit']), 'metadata' => ['pagination' => ['total' => 130]]]));
        $this->assertSame(130, app(GlueUpSync::class)->members()['total']);
        Http::assertSentCount(2);
    }

    public function test_signing_in_creates_the_account_and_opens_glue_up_signed_in(): void
    {
        $this->connect(['glueup_sign_in' => true, 'glueup_sync_events' => true, 'single_session' => false]); // the test client keeps no cookies
        GlueUpMember::create(['member_id' => 1, 'email' => 'member@test.com', 'membership_type' => 'Full Member']);
        GlueUpEvent::create(['event_id' => 5, 'title' => 'Summit', 'starts_at' => now()->addDay()]);
        $this->fakeSignIn();

        $this->get('/login')->assertSee('Log in with Glue Up');
        $this->post('/login/glue-up', ['email' => 'member@test.com', 'password' => 'pw'])->assertRedirect(route('my-learning'));
        $user = User::where('email', 'member@test.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->is_member && $user->hasVerifiedEmail() && $user->hasRole('learner'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/user/session') && $r['passphrase']['value'] === md5('pw'));
        $this->get('/events/5/register')->assertRedirect('https://eb-service.glueup.com?token=abc');
    }

    public function test_sign_in_is_refused_for_staff_unverified_addresses_and_wrong_passwords(): void
    {
        $this->connect(['glueup_sign_in' => true]);
        $this->user('member@test.com', ['email_verified_at' => now()])->assignRole('admin');
        $this->fakeSignIn();
        $this->post('/login/glue-up', ['email' => 'member@test.com', 'password' => 'pw'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sign_in_needs_an_address_verified_by_glue_up(): void
    {
        $this->connect(['glueup_sign_in' => true]);
        $this->fakeSignIn(['verified' => false]);
        $this->post('/login/glue-up', ['email' => 'member@test.com', 'password' => 'pw'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_an_unproven_registration_loses_its_password_when_the_owner_signs_in(): void
    {
        $this->connect(['glueup_sign_in' => true]);
        $squatter = $this->user('member@test.com');
        $this->fakeSignIn();
        $this->post('/login/glue-up', ['email' => 'member@test.com', 'password' => 'pw'])->assertRedirect();
        $this->assertFalse(Hash::check('old-password', $squatter->refresh()->password));
    }

    public function test_links_to_other_sites_are_not_followed(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['value' => ['redirect' => 'https://evil-glueup.com/x']])]);
        $this->assertNull(app(GlueUpClient::class)->signedInLink('t', '/x'));
    }

    public function test_the_admin_page_saves_the_key_encrypted_and_reports_the_connection(): void
    {
        $this->actingAs($this->user('admin@test.com', ['email_verified_at' => now()])->assignRole('admin'));
        Http::fake(['*/finance/*' => Http::response(['errors' => [['messages' => ['No permission']]]], 403), '*' => Http::response($this->page([['id' => 1]]))]);

        Livewire::test(GlueUp::class)->assertOk()
            ->fillForm(['glueup_public_key' => ' acpm ', 'private_key' => 'top-secret', 'glueup_sync_events' => true])
            ->call('save')->assertHasNoFormErrors()->assertDontSee('top-secret')
            ->call('test')->assertNotified('Partly connected');

        $this->assertSame('acpm', Setting::get('glueup_public_key'));
        $this->assertStringNotContainsString('top-secret', json_encode(Setting::pluck('value', 'key')));
        Livewire::test(GlueUp::class)->call('save'); // an empty field keeps the saved key
        $this->assertTrue(app(GlueUpClient::class)->configured());
    }
}
