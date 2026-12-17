<?php

namespace Tests\Feature;

use App\Filament\Pages\GlueUpImport as ImportPage;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\GlueUpMembers\Pages\ManageGlueUpMembers;
use App\Filament\Resources\Leads\Pages\ManageLeads;
use App\Models\Campaign;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Services\Certificates\CertificateService;
use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpException;
use App\Services\GlueUp\GlueUpImport;
use App\Services\GlueUp\GlueUpSync;
use App\Services\MarketingConsent;
use App\Services\Memberships;
use App\Support\IdNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Invented people only: the real exports must never end up in this public repository. */
class MembersAndLeadsTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '8001015009087';

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner', 'editor', 'facilitator', 'group_leader'] as $role) {
            Role::findOrCreate($role);
        }
        Http::preventStrayRequests();
        Notification::fake();
        Storage::fake('local');
        $this->travelTo('2026-12-17 10:00');
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    private function user(string $email, string $role = 'learner', array $extra = []): User
    {
        return tap(User::create(['name' => 'Test Person', 'email' => $email, 'password' => Hash::make('password1'), 'email_verified_at' => now()] + $extra))->assignRole($role);
    }

    private function sheet(array $rows): string
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'gu').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $path;
    }

    private function contact(int $id, string $first, string $email, array $extra = []): array
    {
        $r = $extra + ['company' => 'Build Co (Pty) Ltd', 'active' => 'No', 'unsub' => 'No', 'supp' => 'No', 'mr' => '', 'ms' => '', 'gender' => '', 'province' => '', 'type' => '', 'number' => '', 'seal' => '', 'lists' => '', 'events' => 0];

        return [$first, 'Surname', 'Project Manager', $email, '0821234567', $r['company'], 'N/A', $r['active'], 'No', 'No', $r['unsub'], $r['supp'], 'Yes', '2024-01-02 10:00:00', $r['mr'], '', '', $r['ms'], $r['gender'], '1980-01-01', $r['province'], $r['type'], $r['number'], $r['seal'], $id, $r['lists'], $r['events']];
    }

    private function contacts(array ...$people): string
    {
        return $this->sheet([
            ['First Name', 'Last Name', 'Title/Position', 'Email Address', 'Phone', 'Company', 'Owner', 'Active Member', 'Company is Member', 'Event Speaker', 'Unsubscribed', 'Suppressed', 'Registered User', 'Date Created (GMT+2 Harare)', 'Title', '', '', '', 'Gender', 'Date of Birth (GMT+2 Harare)', 'State/Province', 'Membership Type', 'ACPM Membership Number', 'Seal_URL', 'Contact ID #', 'Contact Lists', 'Total Registered Events'],
            ['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Mr', 'Mrs', 'Miss', 'Ms'],
            ...$people,
        ]);
    }

    private function members(array ...$rows): string
    {
        return $this->sheet([
            ['First Name', 'Last Name', 'Company Name', 'Membership Type', 'Internal Membership Type Name', 'Membership Type', 'Member Since (GMT+2 Harare)', 'Expiration Date (GMT+2 Harare)', 'Email Address', 'ID or Passport Number', 'ACPM Membership Number', 'Admin Contact Email', 'Name', 'Membership Number', 'Contact ID #'],
            ...$rows,
        ]);
    }

    private function exports(): array
    {
        return [
            $this->members(
                ['Active', 'Person', 'Build Co', 'CPM Full Member', 'Full Member', '', '2021-01-01 00:00:01', '2026-12-31 00:00:01', 'active@x.test', self::ID, 'M1', 'active@x.test', '', '', 11],
                ['Active', 'Person', 'Build Co', '', 'Full Corporate Member', 'Full Corporate', '2021-01-01 00:00:01', '2026-12-31 00:00:01', 'active@x.test', '', '', 'active@x.test', 'Build Co', 'C.1', 11],
            ),
            $this->sheet([
                ['Company Name', 'Phone', 'Email Address', 'Active Member', 'Event Sponsor', 'Date Created (GMT+2 Harare)', 'Membership Number', 'Membership Type', 'Company ID #'],
                ['Build Co (Pty) Ltd', '', '', 'Yes', 'No', '2022-01-01 00:00:00', 'C.1', 'Full corporate', 1],
                ['BUILD CO', '011 555 0000', '', 'No', 'Yes', '2022-01-01 00:00:00', '', '', 2],
                ['Old Corp', '', '', 'No', 'No', '2022-01-01 00:00:00', 'C.2', 'Full Gorporate', 3],
                ['N/a', '', '', 'No', 'No', '2022-01-01 00:00:00', '', '', 4],
            ]),
            $this->contacts(
                $this->contact(11, 'Active', 'Active@X.test', ['active' => 'Yes', 'mr' => 'x', 'gender' => 'Make', 'province' => 'guateng', 'type' => 'CPM Full Member', 'number' => 'M1', 'seal' => 'https://seals.prod.privyseal.io/qrcode/1', 'unsub' => 'Yes']),
                $this->contact(12, 'Former', 'former@x.test', ['number' => 'M2', 'seal' => 'C:\\My documents\\certificate.pdf', 'lists' => '37th CIC; Expired Members']),
                $this->contact(13, 'Lead', 'lead@x.test', ['ms' => 'x', 'type' => 'CPM Associate Member', 'lists' => '37th CIC', 'events' => 3, 'province' => 'KWA-ZULU NATAL']),
                $this->contact(14, 'Nocompany', 'solo@x.test', ['company' => 'Private', 'number' => 'None', 'supp' => 'Yes']),
                $this->contact(16, 'Placeholder', 'tbc1@x.test'),
            ),
        ];
    }

    public function test_the_three_exports_become_members_former_members_leads_and_companies(): void
    {
        $import = app(GlueUpImport::class);
        $files = $this->exports();

        $try = $import->run($files, true);
        $this->assertSame([0, 0, 0], [GlueUpMember::count(), Lead::count(), Company::count()], 'a check saves nothing');

        $done = $import->run($files);
        $this->assertSame($try['count'], $done['count']);
        $this->assertSame([1, 1, 2, 2, 1], [$done['count']['members_new'], $done['count']['lapsed_new'], $done['count']['leads_new'], $done['count']['companies_new'], $done['count']['companies_joined']]);

        $active = GlueUpMember::firstWhere('email', 'active@x.test');
        $this->assertSame(['active', 'CPM Full Member', 'M1', '2026-12-31', 'Mr', 'Male', 'Gauteng', 'no'], [$active->status, $active->membership_type, $active->member_no, $active->expires_at->toDateString(), $active->title, $active->gender, $active->province, $active->consent]);
        $this->assertSame('https://seals.prod.privyseal.io/qrcode/1', $active->seal_url);
        $this->assertSame(self::ID, $active->id_number);
        $this->assertStringNotContainsString(self::ID, (string) DB::table('glueup_members')->where('id', $active->id)->value('id_number'));
        $this->assertStringNotContainsString(self::ID, $active->toJson());

        $former = GlueUpMember::firstWhere('email', 'former@x.test');
        $this->assertSame(['lapsed', false, null], [$former->status, $former->is_active, $former->seal_url]);

        $lead = Lead::firstWhere('email', 'lead@x.test');
        $this->assertSame(['CPM Associate Member', ['37th CIC'], 3, 'KwaZulu-Natal', 'Ms', 'unknown'], [$lead->interest, $lead->lists, $lead->events_registered, $lead->province, $lead->title, $lead->consent]);
        $this->assertSame([null, null, 'no'], [($l = Lead::firstWhere('email', 'solo@x.test'))->company, $l->company_id, $l->consent]);

        $this->assertSame(['Placeholder Surname (not imported)'], $done['notes']['People without a working email address']);

        $company = Company::firstWhere('search_name', 'build co');
        $this->assertSame(['active', '2026-12-31', 'active@x.test', [2], '011 555 0000', true], [$company->membership_status, $company->membership_expires_at->toDateString(), $company->contact_email, $company->glueup_aliases, $company->phone, $company->is_sponsor]);
        $this->assertSame(3, $company->members()->count());
        $this->assertSame('lapsed', Company::firstWhere('name', 'Old Corp')->membership_status);
        Notification::assertNothingSent();
    }

    public function test_importing_again_adds_only_what_is_new_and_keeps_changes_made_here(): void
    {
        $import = app(GlueUpImport::class);
        $import->run($this->exports());
        $lead = Lead::firstWhere('email', 'lead@x.test');
        $lead->update(['phone' => '011 111 1111', 'stage' => 'contacted', 'consent' => 'yes']);
        app(Memberships::class)->renew($member = GlueUpMember::firstWhere('email', 'active@x.test'), now()->setDate(2028, 12, 31));

        $again = $import->run($this->exports());
        $this->assertSame([0, 0, 0, 0], [$again['count']['members_new'], $again['count']['lapsed_new'], $again['count']['leads_new'], $again['count']['companies_new']]);
        $this->assertSame(['011 111 1111', 'contacted', 'yes'], [$lead->refresh()->phone, $lead->stage, $lead->consent]);
        $this->assertSame('2028-12-31', $member->refresh()->expires_at->toDateString(), 'an older file does not shorten a renewal');

        $next = $import->run([$this->contacts($this->contact(13, 'Lead', 'lead@x.test', ['active' => 'Yes']), $this->contact(15, 'Fresh', 'fresh@x.test'))]);
        $this->assertSame([1, 1], [$next['count']['leads_converted'], $next['count']['leads_new']]);
        $this->assertTrue(GlueUpMember::firstWhere('email', 'lead@x.test')->is_active);
        $this->assertNotNull($lead->refresh()->converted_at);
    }

    public function test_wrong_and_double_files_are_refused(): void
    {
        foreach ([[$this->sheet([['Name', 'Colour'], ['A', 'Red']])], [$this->contacts(), $this->contacts()], [__FILE__]] as $files) {
            try {
                app(GlueUpImport::class)->run($files);
                $this->fail('should be refused');
            } catch (GlueUpException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_accounts_follow_the_register_and_lapse_after_the_days_acpm_sets(): void
    {
        $member = $this->user('active@x.test', extra: ['member_no' => 'typed']);
        $former = $this->user('former@x.test', extra: ['is_member' => true]);
        app(GlueUpImport::class)->run($this->exports());

        $this->assertSame([true, 'active', 'CPM Full Member', 'M1'], [$member->refresh()->is_member, $member->membership_status, $member->membership_grade, $member->member_no]);
        $this->assertSame([false, 'lapsed'], [$former->refresh()->is_member, $former->membership_status]);
        $this->assertTrue(Company::managedBy($member)->exists());

        $this->travelTo('2026-12-31 23:00');
        app(Memberships::class)->refresh();
        $this->assertSame('active', $member->refresh()->membership_status, 'the last day still counts');

        $this->travelTo('2027-01-15');
        app(Memberships::class)->refresh();
        $this->assertSame([true, 'due'], [$member->refresh()->is_member, $member->membership_status]);

        $this->travelTo('2027-02-01');
        app(Memberships::class)->refresh();
        $this->assertSame([false, 'lapsed'], [$member->refresh()->is_member, $member->membership_status]);
        $this->assertSame('lapsed', Company::firstWhere('search_name', 'build co')->membership_status);

        Setting::put('membership_rules', ['auto' => false]);
        app(Memberships::class)->refresh();
        $this->assertSame('due', $member->refresh()->membership_status, 'only ends by hand');

        app(Memberships::class)->renew(GlueUpMember::firstWhere('email', 'active@x.test'), now()->setDate(2027, 12, 31));
        $this->assertSame([true, 'active'], [$member->refresh()->is_member, $member->membership_status]);
    }

    public function test_a_lead_becomes_a_member_by_hand_and_can_go_back(): void
    {
        $this->actingAs($this->user('admin@x.test', 'admin'));
        app(GlueUpImport::class)->run($this->exports());
        $lead = Lead::firstWhere('email', 'lead@x.test');

        Livewire::test(ManageLeads::class)->assertOk()->assertCanSeeTableRecords([$lead])
            ->callTableAction('convert', $lead, ['paid' => false, 'membership_type' => 'CPM Associate Member'])->assertHasTableActionErrors(['paid']);
        Livewire::test(ManageLeads::class)->callTableAction('convert', $lead, ['paid' => true, 'member_no' => 'A9', 'payment_reference' => 'EFT 1'])->assertHasNoTableActionErrors();

        $member = GlueUpMember::firstWhere('email', 'lead@x.test');
        $this->assertSame(['active', 'CPM Associate Member', 'A9', '2027-12-31', ['37th CIC'], 3], [$member->status, $member->membership_type, $member->member_no, $member->expires_at->toDateString(), $member->lists, $member->events_registered]);
        $this->assertSame('Test Person', $lead->refresh()->converted_by);
        Livewire::test(ManageLeads::class)->assertCanNotSeeTableRecords([$lead]);
        Livewire::test(ManageLeads::class, ['activeTab' => 'converted'])->assertCanSeeTableRecords([$lead]);
        Notification::assertSentOnDemand(LmsNotification::class, fn ($n, $channels, $to) => $to->routes['mail'] === 'lead@x.test' && $n->type === 'account_link');

        Livewire::test(ManageGlueUpMembers::class)->callTableAction('revert', $member);
        $this->assertNull($lead->refresh()->converted_at);
        $this->assertFalse(GlueUpMember::whereKey($member->id)->exists());
    }

    public function test_glue_up_recognises_imported_members_and_converts_leads_who_joined(): void
    {
        app(GlueUpImport::class)->run($this->exports());
        GlueUpClient::storePrivateKey('secret');
        Setting::put('glueup_public_key', 'acpm');
        Setting::put('glueup_sync_members', true);
        $row = fn (int $id, string $email, string $last, string $type = 'Full Member') => ['membership' => ['id' => $id + 100, 'membershipType' => ['title' => $type]], 'individualMember' => ['id' => $id, 'emailAddress' => ['value' => $email], 'givenName' => 'Other', 'familyName' => $last, 'phone' => ['value' => '999']]];
        $page = fn (array $rows) => ['value' => $rows, 'metadata' => ['pagination' => ['total' => count($rows)]]];
        Http::fakeSequence()
            ->push($page([$row(501, 'active@x.test', 'Person'), $row(502, 'lead@x.test', 'Surname', 'Associate Member'), $row(503, 'new@x.test', 'New'), $row(504, 'active@x.test', 'Person', 'Full Corporate Member')]))
            ->push($page([$row(502, 'lead@x.test', 'Surname', 'Full Member'), $row(503, 'new@x.test', 'New')]));

        $result = app(GlueUpSync::class)->members();
        $this->assertSame([1, 1], [$result['new'], $result['converted']]);
        $this->assertSame(4, GlueUpMember::count(), 'nobody twice');
        $active = GlueUpMember::firstWhere('email', 'active@x.test');
        $this->assertSame(['Active', '0821234567', 'CPM Full Member', 501, '2026-12-31'], [$active->first_name, $active->phone, $active->membership_type, $active->member_id, $active->expires_at->toDateString()]);
        $this->assertSame('Glue Up', Lead::firstWhere('email', 'lead@x.test')->converted_by);

        $this->travel(1)->hours();
        app(GlueUpSync::class)->members();
        $this->assertSame(['active', '2026-12-17'], [$active->refresh()->status, $active->left_at->toDateString()]);
        $this->assertSame('Full Member', GlueUpMember::firstWhere('email', 'lead@x.test')->membership_type, 'an upgrade is copied');
        $this->travel(1)->days();
        app(Memberships::class)->refresh();
        $this->assertSame('due', $active->refresh()->status);
        $this->travel(31)->days();
        app(Memberships::class)->refresh();
        $this->assertSame('lapsed', $active->refresh()->status);
    }

    public function test_id_numbers_are_for_the_owner_admins_and_certificates(): void
    {
        $owner = $this->user('active@x.test');
        app(GlueUpImport::class)->run($this->exports());
        $owner->refresh();

        $this->actingAs($owner)->get('/account/profile')->assertOk()->assertDontSee(self::ID)->assertSee('9087')->assertSee('CPM Full Member')->assertSee('Member no. M1');
        $this->get('/account/id-number')->assertOk()->assertExactJson(['id_number' => self::ID]);
        $this->put('/account/profile', ['first_name' => 'A', 'last_name' => 'P', 'email' => 'active@x.test', 'id_number' => '1234567', 'member_no' => 'X'])->assertSessionHasNoErrors();
        $this->assertSame([self::ID, 'M1'], [$owner->refresh()->idNumber(), $owner->member_no]);

        $other = $this->user('other@x.test');
        $this->actingAs($other)->get('/account/id-number')->assertExactJson(['id_number' => null]);
        $this->put('/account/profile', ['first_name' => 'O', 'last_name' => 'T', 'email' => 'other@x.test', 'id_number' => 'A 1234567'])->assertSessionHasNoErrors();
        $this->assertSame('A1234567', $other->refresh()->idNumber());

        $certificate = Certificate::create(['number' => 'T-1', 'user_id' => $owner->id, 'recipient_name' => 'A P', 'course_title' => 'C', 'cpd_credits' => 1, 'issued_at' => now()]);
        $html = fn (string $key) => app(CertificateService::class)->html($certificate, new CertificateTemplate(['fields' => [['key' => $key]]]));
        $this->assertStringContainsString('ID no. '.self::ID, $html('id_number'));
        $this->assertStringContainsString('ID no. *********9087', $html('id_number_masked'));
        $this->assertStringNotContainsString('9087', $html('member_no'));
        $this->get('/verify/T-1')->assertOk()->assertDontSee('9087');

        $this->actingAs($this->user('admin@x.test', 'admin'));
        $member = GlueUpMember::firstWhere('email', 'active@x.test');
        Livewire::test(ManageGlueUpMembers::class)->mountTableAction('edit', $member)->assertDontSee(self::ID);
        Livewire::test(ManageGlueUpMembers::class)->mountTableAction('idNumber', $member)->assertTableActionDataSet(['id_number' => self::ID]);
        $this->assertDatabaseHas('activity_log', ['description' => 'ID number viewed', 'subject_id' => $member->id]);
        $this->assertTrue(IdNumber::suspicious('8001015009088') && ! IdNumber::suspicious(self::ID));
    }

    public function test_the_admin_screens_open_and_only_for_admins(): void
    {
        $this->actingAs($this->user('admin@x.test', 'admin'));
        $files = collect($this->exports())->map(fn ($p, $i) => UploadedFile::fake()->createWithContent("e$i.xlsx", file_get_contents($p)))->all();

        $page = Livewire::test(ImportPage::class)->assertOk()->fillForm(['files' => $files])->call('check')->assertHasNoFormErrors()->assertSee('Nothing has been saved yet')->assertSet('checked', true);
        $this->assertSame(0, Lead::count());
        $page->call('import')->assertNotified('Imported')->assertSee('This was imported');
        $this->assertSame(2, Lead::count());
        $this->assertSame([], Storage::disk('local')->files(GlueUpImport::FOLDER), 'the files are gone');

        $active = GlueUpMember::firstWhere('email', 'active@x.test');
        Livewire::test(ManageGlueUpMembers::class)->assertOk()->assertCanSeeTableRecords([$active])
            ->callAction('rules', ['auto' => true, 'grace' => 0, 'reminders' => false, 'id_on_cpd' => false])->assertHasNoActionErrors();
        $this->assertSame(0, Memberships::rules()['grace']);
        Livewire::test(ManageGlueUpMembers::class)->callTableAction('edit', $active, ['position' => 'Director'])->assertHasNoTableActionErrors();
        $this->assertSame(['Director', self::ID], [$active->refresh()->position, $active->id_number]);
        Livewire::test(ManageGlueUpMembers::class)->callTableBulkAction('export', [$active], ['ids' => false])->assertFileDownloaded('acpm-members-2026-12-17.csv');
        Livewire::test(ListCompanies::class)->assertOk()->assertCanSeeTableRecords(Company::accounts()->get());
        Livewire::test(EditCompany::class, ['record' => Company::first()->id])->assertOk()->call('save')->assertHasNoFormErrors();

        $this->actingAs($this->user('editor@x.test', 'editor'));
        foreach (['acpm-members', 'leads', 'glue-up-import'] as $page) {
            $this->get('/admin/'.$page)->assertForbidden();
        }
    }

    public function test_renewal_reminders_go_out_once_for_each_date(): void
    {
        app(GlueUpImport::class)->run($this->exports());
        $this->assertSame(0, app(Memberships::class)->remind(), 'off until ACPM switches them on');
        Setting::put('membership_rules', ['reminders' => true, 'reminder_days' => ['30', '7']]);
        $this->assertSame([1, 0], [app(Memberships::class)->remind(), app(Memberships::class)->remind()]);
        $this->travelTo('2026-12-27');
        $this->assertSame([1, 0], [app(Memberships::class)->remind(), app(Memberships::class)->remind()]);
    }

    public function test_marketing_choices_of_members_are_respected(): void
    {
        app(GlueUpImport::class)->run($this->exports());
        $consent = app(MarketingConsent::class);
        $this->assertFalse($consent->allowed('active@x.test'));
        $consent->set('former@x.test', true, 'test');
        $campaign = new Campaign(['audiences' => ['lapsed', 'members', 'leads'], 'course_ids' => []]);
        $this->assertSame(['former@x.test'], $campaign->audience()->keys()->all());
        $consent->set('former@x.test', false, 'test');
        $this->assertSame([], $campaign->audience()->all());
        $this->assertNull(Lead::firstWhere('email', 'former@x.test'), 'a member does not become a lead by opting out');
    }

    public function test_a_typed_company_name_does_not_open_a_managed_account(): void
    {
        app(GlueUpImport::class)->run($this->exports());
        $company = Company::firstWhere('search_name', 'build co');
        $this->user('active@x.test');
        app(\App\Services\CompanyService::class)->linkUser(User::firstWhere('email', 'active@x.test'));
        $lead = $this->user('lead@x.test');
        app(\App\Services\CompanyService::class)->linkUser($lead);
        $this->assertSame('requested', CompanyMember::where(['company_id' => $company->id, 'email' => 'lead@x.test'])->value('status'));
    }
}
