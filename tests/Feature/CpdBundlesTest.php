<?php

namespace Tests\Feature;

use App\Filament\Resources\FormDefinitions\Pages\EditFormDefinition;
use App\Livewire\FormWizard;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Course;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\FormDefinition;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Services\Commerce\CartService;
use App\Services\CompletionService;
use App\Services\CoursePack;
use App\Services\EnrolmentService;
use App\Support\FormEngine;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Multi-step forms built in the admin panel, the CPD registration form, and bundles with their certificate. Invented people only. */
class CpdBundlesTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANY_PAYS = "Through my company's ACPM corporate account – my company is paying";

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner'] as $r) {
            Role::findOrCreate($r, 'web');
        }
    }

    private function form(): FormDefinition
    {
        return FormDefinition::where('slug', 'cpd-registration')->firstOrFail(); // added by its migration
    }

    private function course(string $title, array $extra = []): Course
    {
        return Course::create($extra + ['title' => $title, 'slug' => str($title)->slug(), 'status' => 'published', 'published_at' => now(), 'access_mode' => 'buy', 'price_cents' => 70000, 'format' => 'online', 'cpd_credits' => 3]);
    }

    private function bundle(): Course
    {
        $a = $this->course('Alpha Talk', ['summary' => 'Alpha summary', 'cpd_activity_code' => 'CODE/A']);
        $b = $this->course('Bravo Talk', ['cpd_activity_code' => 'CODE/B']);
        $bundle = $this->course('Test Bundle', ['format' => 'bundle', 'price_cents' => 140000, 'cpd_credits' => 6, 'enrol_form_id' => $this->form()->id]);
        $bundle->bundledCourses()->attach([$a->id => ['sort' => 1, 'label' => 'Topic of alpha'], $b->id => ['sort' => 2, 'label' => null]]);

        return $bundle;
    }

    /** Fills the CPD registration form step by step as a learner would. */
    private function fill(Testable $page, array $extra = [], bool $guest = true): Testable
    {
        $page->set('answers.title', 'Dr')->set('answers.first_name', 'Thandi')->set('answers.last_name', 'Testperson')
            ->set('answers.mobile', '0820000000')->set('answers.province', 'Gauteng')->set('answers.employer', 'Invented Builders')
            ->set('answers.job_title', 'Project manager')->set('answers.employment_status', 'Employed – Private Sector');
        if ($guest) {
            $page->set('answers.email', 'thandi@example.com');
        }
        $page->call('next')->assertHasNoErrors()
            ->set('answers.take_up', $extra['take_up'] ?? 'As an individual – I am paying for myself');
        foreach ($extra['company'] ?? [] as $k => $v) {
            $page->set('answers.'.$k, $v);
        }
        $page->call('next')->assertHasNoErrors()
            ->set('answers.acpm_member', 'Yes')->set('answers.acpm_member_no', 'M123')
            ->set('answers.other_va', 'Yes')->set('answers.associations.0.name', 'Invented Association')
            ->call('next')->assertHasNoErrors()
            ->set('answers.sacpcmp', 'Yes')->set('answers.sacpcmp_no', 'SAC-999')
            ->set('answers.sacpcmp_category', 'Professional Construction Project Manager (PrCPM)')->set('answers.sacpcmp_status', 'Active')
            ->set('answers.sacpcmp_consent', 'Yes, I consent. I authorise the ACPM Training Hub to submit my personal and relevant CPD participation information directly to the SACPCMP for the purpose of recording my CPD credits.')
            ->set('answers.other_council', 'Yes')
            ->set('answers.councils.0.council', 'ECSA – Engineering Council of South Africa')->set('answers.councils.0.number', 'E-1')
            ->set('answers.councils.0.category', 'Professional Engineer (Pr Eng)')->set('answers.councils.0.status', 'Active')
            ->call('next')->assertHasNoErrors();
        if ($guest) {
            $page->set('answers.password', 'secret123')->set('answers.password_confirmation', 'secret123')->call('next')->assertHasNoErrors();
        }

        return $page->set('answers.declare_accurate', true)->set('answers.declare_cpd', true)->set('answers.declare_terms', true)->set('answers.marketing', true);
    }

    public function test_the_engine_shows_fields_only_after_the_right_answers(): void
    {
        $item = ['type' => 'text', 'name' => 'x', 'show_if' => [['field' => 'member', 'operator' => 'is', 'value' => 'Yes']]];
        $this->assertFalse(FormEngine::visible($item, ['member' => 'No']));
        $this->assertTrue(FormEngine::visible($item, ['member' => 'yes ']));
        $this->assertTrue(FormEngine::visible(['show_if' => [['field' => 'a', 'operator' => 'any_of', 'value' => "One\nTwo"]]], ['a' => 'Two']));
        $this->assertTrue(FormEngine::visible(['show_if' => [['field' => 'a', 'operator' => 'filled']]], ['a' => ['x']]));

        $council = ['type' => 'select', 'options' => "Professional\nOther", 'options_from' => 'council', 'option_sets' => [['when' => 'ECSA', 'options' => "Pr Eng\nCandidate"]]];
        $this->assertSame(['Pr Eng', 'Candidate'], FormEngine::options($council, [], ['council' => 'ECSA']));
        $this->assertSame(['Professional', 'Other'], FormEngine::options($council, [], ['council' => 'SACAP']));

        $form = $this->form();
        $this->assertTrue(FormEngine::isAdvanced($form));
        $this->assertSame(['About you', 'How you are taking this up', 'Professional association membership', 'Professional council registration', 'Your account', 'Declaration and consent'], array_column(FormEngine::steps($form), 'title'));
    }

    public function test_a_visitor_registers_once_through_the_form_and_goes_on_to_pay_for_the_bundle(): void
    {
        $bundle = $this->bundle();
        $this->post(route('cart.add-course', $bundle))->assertRedirect(url('/forms/cpd-registration?for='.$bundle->slug));
        $this->get(url('/forms/cpd-registration?for='.$bundle->slug))->assertOk()->assertSee('CPD registration')->assertSee('Test Bundle');

        $page = Livewire::test(FormWizard::class, ['form' => $this->form(), 'for' => $bundle->slug]);
        $page->call('next')->assertHasErrors(['answers.first_name', 'answers.email']); // step 1 is checked before going on
        $this->fill($page)->call('submit')->assertHasNoErrors()->assertRedirect(route('checkout'));

        $user = User::where('email', 'thandi@example.com')->firstOrFail();
        $this->assertSame(Auth::id(), $user->id);
        $this->assertSame(['Thandi', 'Testperson', '0820000000', 'Invented Builders', 'M123', 'SAC-999', true], [$user->first_name, $user->last_name, $user->phone, $user->company, $user->member_no, $user->council_reg_no, (bool) $user->marketing_opt_in]);
        $this->assertTrue($user->hasRole('learner'));

        $answers = $this->form()->submissions()->where('user_id', $user->id)->firstOrFail()->data;
        $this->assertArrayNotHasKey('password', $answers);
        $this->assertSame([['name' => 'Invented Association', 'number' => null]], $answers['associations']);
        $this->assertSame('Professional Engineer (Pr Eng)', $answers['councils'][0]['category']);
        $this->assertStringStartsWith('Yes, I consent.', $answers['sacpcmp_consent']);
        $this->assertArrayNotHasKey('company_name', $answers); // it never showed
        $this->assertSame([$bundle->id], app(CartService::class)->current()->items->pluck('product.course_id')->all());

        // the second time, no form: straight to checkout
        $user->forceFill(['active_session_id' => null])->save(); // a new browser session, as one-session-at-a-time expects
        $this->actingAs($user);
        $this->post(route('cart.add-course', $bundle))->assertRedirect(route('checkout'));
        $this->get(route('account.profile'))->assertOk()->assertSee('My registration details')->assertSee('CPD registration (individuals)');
    }

    public function test_a_known_email_address_signs_in_instead_of_making_a_second_account(): void
    {
        User::factory()->create(['email' => 'thandi@example.com']);
        $this->fill(Livewire::test(FormWizard::class, ['form' => $this->form()]))->call('submit')->assertRedirect(route('register.found'));
        $this->assertSame(1, User::count());
        $this->assertSame(0, $this->form()->submissions()->count());
    }

    public function test_an_employee_asks_the_company_to_confirm_and_does_not_pay(): void
    {
        $bundle = $this->bundle();
        $company = Company::create(['name' => 'Invented Builders (Pty) Ltd', 'status' => 'active', 'is_listed' => true]);
        $user = User::factory()->create(['email' => 'emp@example.com']);
        $this->actingAs($user);

        $page = Livewire::test(FormWizard::class, ['form' => $this->form(), 'for' => $bundle->slug])->assertSet('answers.email', 'emp@example.com'); // from the account
        $this->fill($page, ['take_up' => self::COMPANY_PAYS, 'company' => ['company_name' => 'Invented Builders (Pty) Ltd']], false)
            ->call('submit')->assertHasNoErrors()->assertRedirect(route('courses.show', $bundle));

        $this->assertSame('requested', CompanyMember::where('company_id', $company->id)->where('user_id', $user->id)->value('status'));
        $this->assertTrue(app(CartService::class)->current()->items->isEmpty());
    }

    public function test_someone_enrolling_colleagues_goes_to_the_company_page(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'boss@example.com']));
        $page = Livewire::test(FormWizard::class, ['form' => $this->form(), 'for' => $this->bundle()->slug])->set('answers.email', 'boss@example.com');
        $this->fill($page, ['take_up' => 'On behalf of my company – to enrol colleagues', 'company' => ['company_name' => 'My company is not listed', 'company_other' => 'New Co']], false)
            ->call('submit')->assertHasNoErrors()->assertRedirect(url('/my-learning/company'));
        $this->assertSame('New Co', $this->form()->submissions()->latest('id')->first()->data['company_other']);
    }

    public function test_finishing_every_programme_completes_the_bundle_with_a_certificate_listing_the_topics(): void
    {
        $bundle = $this->bundle()->fresh();
        $bundle->update(['certificate_template_id' => CertificateTemplate::where('name', 'Bundle certificate')->value('id')]);
        $user = User::factory()->create(['council_reg_no' => 'SAC-1']);
        [$a, $b] = $bundle->bundledCourses;

        app(CompletionService::class)->complete(app(EnrolmentService::class)->enrol($user, $a, 'admin')); // done before buying the bundle
        app(EnrolmentService::class)->enrol($user, $bundle, 'purchase');
        $this->assertNull(Enrolment::where('user_id', $user->id)->where('course_id', $bundle->id)->value('completed_at'));

        app(CompletionService::class)->complete(Enrolment::where('user_id', $user->id)->where('course_id', $b->id)->first());
        $this->assertNotNull(Enrolment::where('user_id', $user->id)->where('course_id', $bundle->id)->value('completed_at'));

        $certificate = Certificate::where('user_id', $user->id)->where('course_id', $bundle->id)->firstOrFail();
        $this->assertEquals([
            ['title' => 'Alpha Talk', 'topic' => 'Topic of alpha', 'code' => 'CODE/A', 'cpd' => 3.0],
            ['title' => 'Bravo Talk', 'topic' => 'Bravo Talk', 'code' => 'CODE/B', 'cpd' => 3.0],
        ], $certificate->details['topics']);
        $html = app(CertificateService::class)->html($certificate, $certificate->template);
        $this->assertStringContainsString('1. Topic of alpha · CODE/A · 3 CPD credits', $html);
        $this->assertSame(3, Certificate::where('user_id', $user->id)->count()); // each programme and the bundle
        $this->assertSame(6.0, (float) CpdEntry::where('user_id', $user->id)->sum('credits')); // the bundle adds no hours of its own
    }

    public function test_a_course_file_can_add_bundles_of_existing_programmes(): void
    {
        $this->course('Alpha Talk', ['slug' => 'alpha']);
        $file = tempnam(sys_get_temp_dir(), 'pack');
        $pack = fn (array $bundled) => file_put_contents($file, json_encode(['format' => 'acpm-course-pack', 'version' => 2, 'courses' => [
            ['title' => 'Draft talk', 'slug' => 'draft-talk', 'cpd_activity_code' => 'CODE/D', 'lesson' => ['title' => 'Content']],
            ['title' => 'Pack bundle', 'slug' => 'pack-bundle', 'format' => 'bundle', 'price_cents' => 140000, 'certificate' => 'Bundle certificate', 'enrol_form' => 'cpd-registration', 'bundled' => $bundled],
        ]]));

        $pack([['slug' => 'missing']]);
        try {
            app(CoursePack::class)->run($file, true);
            $this->fail('A bundle of a missing programme was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('"missing"', $e->getMessage());
        }

        $pack([['slug' => 'alpha', 'label' => 'A topic'], ['slug' => 'draft-talk']]);
        app(CoursePack::class)->run($file, false);
        $bundle = Course::where('slug', 'pack-bundle')->firstOrFail();
        $this->assertSame(['draft', 'bundle', 'Bundle certificate', 'cpd-registration'], [$bundle->status, $bundle->format, $bundle->certificateTemplate?->name, $bundle->enrolForm?->slug]);
        $this->assertSame(['alpha', 'draft-talk'], $bundle->bundledCourses->pluck('slug')->all());
        $this->assertSame('CODE/D', Course::where('slug', 'draft-talk')->value('cpd_activity_code'));
    }

    public function test_the_form_builder_edits_steps_conditions_and_rules(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $form = $this->form();
        $this->get('/admin/form-definitions/'.$form->id.'/edit')->assertOk()->assertSee('STEP: About you')->assertSee('What happens after sending');

        $fields = $form->fields;
        $fields[] = ['type' => 'step', 'label' => 'Extra step'];
        $fields[] = ['type' => 'text', 'label' => 'Favourite colour', 'name' => 'colour', 'required' => true, 'show_if' => [['field' => 'acpm_member', 'operator' => 'is', 'value' => 'Yes']]];
        Livewire::test(EditFormDefinition::class, ['record' => $form->id])->fillForm(['fields' => $fields, 'settings.remember' => false])->call('save')->assertHasNoFormErrors();

        $form->refresh();
        $this->assertSame('Extra step', FormEngine::steps($form)[6]['title']);
        // settings that are not on the one-line list survive saving
        $country = collect($form->fields)->firstWhere('name', 'country');
        $this->assertStringContainsString('Zimbabwe', $country['options']);
        $this->assertSame('South Africa', collect($form->fields)->firstWhere('name', 'province')['show_if'][0]['value']);
        $this->assertCount(5, collect($form->fields)->firstWhere('name', 'councils')['fields']);

        // a field is changed in its pop-up
        $page = Livewire::test(EditFormDefinition::class, ['record' => $form->id]);
        $key = collect($page->get('data.fields'))->search(fn ($f) => ($f['name'] ?? null) === 'job_title');
        $page->callAction(TestAction::make('edit')->schemaComponent('fields')->arguments(['item' => $key]), ['type' => 'text', 'label' => 'Job title', 'name' => 'job_title', 'required' => false])
            ->assertHasNoActionErrors()->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Job title', false], [collect($form->fresh()->fields)->firstWhere('name', 'job_title')['label'], collect($form->fresh()->fields)->firstWhere('name', 'job_title')['required']]);
        $this->assertFalse((bool) FormEngine::setting($form, 'remember'));
        $this->assertSame('/my-learning/company', collect(FormEngine::setting($form, 'rules'))->firstWhere('action', 'redirect')['url']);
    }

    public function test_answers_read_well_in_emails_and_exports(): void
    {
        $lines = FormEngine::readable($this->form(), ['first_name' => 'Thandi', 'declare_accurate' => true, 'councils' => [['council' => 'ECSA – Engineering Council of South Africa', 'number' => 'E-1']]]);
        $this->assertSame('Thandi', $lines['Full names']);
        $this->assertSame('Yes', $lines['I confirm that the information provided is accurate and that my personal and professional registration details are correct.']);
        $this->assertSame('Professional council: ECSA – Engineering Council of South Africa; Registration number: E-1', $lines['Other professional councils 1']);
    }
}
