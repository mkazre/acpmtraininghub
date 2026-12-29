<?php

namespace Tests\Feature;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\CpdEntry;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The CPD validation table of a programme, on its page and its certificates. */
class CpdDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function cic(int $n, string $suffix = 'th', array $extra = []): Course
    {
        return Course::create($extra + [
            'title' => $n.$suffix.' Construction Industry Conversation (CIC)', 'slug' => $n.$suffix.'-cic', 'summary' => 'Topic '.$n,
            'status' => 'published', 'published_at' => now(), 'access_mode' => 'buy', 'price_cents' => 70000, 'format' => 'conversation', 'cpd_credits' => 3,
            'cpd_activity_code' => 'CPDOD/ACPM/V/1/0'.$n,
            'description' => '<p><em>Organised by:</em> ACPM</p><table><tbody><tr><td><strong>CPD activity code</strong></td><td>CPDOD/ACPM/V/1/0'.$n.'</td></tr></tbody></table><p>Keep this.</p>',
        ]);
    }

    public function test_the_change_for_the_conversations_follows_acpm_s_instruction(): void
    {
        $old = $this->cic(18);
        $invited = $this->cic(27, 'th', ['description' => '<p>In collaboration with: DPWI</p><div aria-hidden="true"><table><tr><td>Name of Activity Validation Number</td><td>SACPCMP/CPD/19/029/RV</td></tr></table></div>']);
        $other = Course::create(['title' => 'Contract Management', 'slug' => 'cm', 'status' => 'published', 'cpd_credits' => 3]);
        $bundle = Course::create(['title' => 'A bundle', 'slug' => 'b', 'format' => 'bundle', 'cpd_credits' => 6]);
        $bundle->bundledCourses()->attach([$old->id => ['sort' => 1], $invited->id => ['sort' => 2]]);
        $user = User::factory()->create();
        CpdEntry::create(['user_id' => $user->id, 'course_id' => $old->id, 'source' => 'course', 'credits' => 3, 'cycle_year' => 2026, 'awarded_at' => now()]);
        Certificate::create(['user_id' => $user->id, 'course_id' => $old->id, 'number' => 'ACPM-T-1', 'recipient_name' => 'Invented Person', 'course_title' => $old->title, 'cpd_credits' => 3, 'issued_at' => now(), 'pdf_path' => 'certificates/x.pdf']);

        (require database_path('migrations/2026_12_29_090000_add_cpd_details.php'))->up();

        $old->refresh();
        $this->assertSame([
            ['Name of Activity', 'Topic 18', true], ['Initial Validation Number', 'SACPCMP/CPD/19/029', true], ['Re-Validation Number', 'SACPCMP/CPD/19/029/RV', true],
            ['Date of Re-Validation', '08 October 2026', false], ['CPD Validity Period', 'Validation Period 1 year (s)', false],
            ['CPD Validity Dates', '08 October 2026 – 08 October 2027', false], ['Category of Activity', 'PPPI', false], ['Maximum CPD Points Awarded', '0.5 Credits', false],
        ], array_map(fn ($r) => [$r['label'], $r['value'], $r['on_certificate']], $old->cpd_details));
        $this->assertSame([0.5, 'SACPCMP/CPD/19/029/RV'], [$old->cpd_credits, $old->cpd_activity_code]);
        $this->assertStringNotContainsString('CPDOD', $old->description);
        $this->assertStringContainsString('Keep this.', $old->description);
        $this->assertSame('PPPI', collect($invited->fresh()->cpd_details)->firstWhere('label', 'Category of Activity')['value']);
        $this->assertStringContainsString('DPWI', $invited->fresh()->description);
        $this->assertStringNotContainsString('<table', $invited->fresh()->description);

        $this->assertNull($other->fresh()->cpd_details);
        $this->assertSame(3.0, $other->fresh()->cpd_credits);
        $this->assertSame(1.0, $bundle->fresh()->cpd_credits);
        $this->assertSame(0.5, (float) CpdEntry::where('course_id', $old->id)->value('credits'));
        $certificate = Certificate::where('number', 'ACPM-T-1')->first();
        $this->assertSame([0.5, null], [(float) $certificate->cpd_credits, $certificate->pdf_path]);
        $this->assertContains('cpd_details', array_column(CertificateTemplate::where('is_default', true)->first()?->fields ?? [['key' => 'cpd_details']], 'key'));

        // running it again changes nothing that was edited since
        $old->update(['cpd_details' => [['label' => 'Edited', 'value' => 'by ACPM']]]);
        (require database_path('migrations/2026_12_29_090000_add_cpd_details.php'))->up();
        $this->assertSame('Edited', $old->fresh()->cpd_details[0]['label']);
    }

    public function test_the_table_shows_on_the_page_and_the_marked_rows_on_certificates(): void
    {
        $course = $this->cic(9, 'th', ['cpd_details' => [
            ['label' => 'Name of Activity', 'value' => 'Topic 9', 'on_certificate' => true],
            ['label' => 'Re-Validation Number', 'value' => 'SACPCMP/CPD/19/029/RV', 'on_certificate' => true],
            ['label' => 'Category of Activity', 'value' => 'Core Knowledge', 'on_certificate' => false],
            ['label' => 'Empty', 'value' => '', 'on_certificate' => true],
        ]]);
        $this->get(route('courses.show', $course))->assertOk()->assertSeeInOrder(['CPD validation', 'Name of Activity', 'Topic 9', 'Re-Validation Number', 'SACPCMP/CPD/19/029/RV', 'Category of Activity'])->assertDontSee('Empty');

        $certificate = Certificate::create(['user_id' => User::factory()->create()->id, 'course_id' => $course->id, 'number' => 'ACPM-T-2', 'recipient_name' => 'Invented Person', 'course_title' => $course->title, 'cpd_credits' => 0.5, 'issued_at' => now()]);
        $template = new CertificateTemplate(['fields' => [['key' => 'cpd_details', 'x' => 50, 'y' => 60]]]);
        $html = app(CertificateService::class)->html($certificate, $template);
        $this->assertStringContainsString("Name of Activity: Topic 9\nRe-Validation Number: SACPCMP/CPD/19/029/RV", $html);
        $this->assertStringNotContainsString('Category of Activity', $html);
    }

    public function test_one_row_can_be_set_on_many_programmes_at_once(): void
    {
        $rows = [['label' => 'Name of Activity', 'value' => 'T'], ['label' => 'Initial Validation Number', 'value' => 'N'], ['label' => 'Re-Validation Number', 'value' => 'R']];
        $added = CourseResource::setDetail($rows, ['label' => 'Date of Initial Validation', 'value' => '12 March 2019', 'after' => 'initial validation number', 'on_certificate' => true], 'T');
        $this->assertSame(['Name of Activity', 'Initial Validation Number', 'Date of Initial Validation', 'Re-Validation Number'], array_column($added, 'label'));
        $this->assertSame('About T', CourseResource::setDetail($rows, ['label' => 'name of activity', 'value' => 'About {topic}'], 'T')[0]['value']);
        $this->assertSame(['Name of Activity', 'Re-Validation Number'], array_column(CourseResource::setDetail($rows, ['label' => 'Initial Validation Number', 'remove' => true], 'T'), 'label'));

        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $a = $this->cic(1, 'st', ['cpd_details' => $rows]);
        $b = $this->cic(2, 'nd', ['cpd_details' => $rows]);
        DB::table('certificates')->insert(['user_id' => User::factory()->create()->id, 'course_id' => $a->id, 'number' => 'ACPM-T-3', 'recipient_name' => 'X', 'course_title' => 'X', 'cpd_credits' => 0.5, 'issued_at' => now(), 'pdf_path' => 'certificates/y.pdf']);

        Livewire::test(ListCourses::class)->callTableBulkAction('cpdDetail', [$a, $b], ['label' => 'Date of Initial Validation', 'value' => '12 March 2019', 'after' => 'Initial Validation Number', 'on_certificate' => false])
            ->assertHasNoTableBulkActionErrors()->assertNotified('Updated 2 programmes');
        foreach ([$a, $b] as $c) {
            $this->assertSame('12 March 2019', collect($c->fresh()->cpd_details)->firstWhere('label', 'Date of Initial Validation')['value']);
        }
        $this->assertNull(DB::table('certificates')->where('number', 'ACPM-T-3')->value('pdf_path'));
    }
}
