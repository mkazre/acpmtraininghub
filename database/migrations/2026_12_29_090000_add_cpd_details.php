<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A programme's CPD validation details as an editable table (label, value, shown on the certificate or not).
 *
 * ACPM's instruction of 29 December 2026 for the Construction Industry Conversations: show the SACPCMP validation only
 * (no more CPDOD/ACPM/... references), the initial and the re-validation separately, the topic as the name of the activity,
 * 0.5 CPD credits and PPPI as the category of every conversation (ACPM, 29 December 2026). Everything set here can be changed afterwards on the programme or with the bulk action in Courses.
 * Programmes that already have details are left alone, so this is safe to run again.
 */
return new class extends Migration
{
    private const INITIAL = 'SACPCMP/CPD/19/029';

    private const REVALIDATION = 'SACPCMP/CPD/19/029/RV';

    private const CREDITS = 0.5;

    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'cpd_details')) {
            Schema::table('courses', fn (Blueprint $t) => $t->json('cpd_details')->nullable()->after('cpd_activity_code'));
        }

        $cics = DB::table('courses')->whereNull('deleted_at')->where('format', '!=', 'bundle')
            ->where('title', 'like', '%Construction Industry Conversation (CIC)%')->get();
        foreach ($cics as $c) {
            if ($c->cpd_details !== null || ! preg_match('/^(\d+)(st|nd|rd|th) Construction Industry Conversation \(CIC\)$/', trim($c->title), $m)) {
                continue;
            }
            $row = fn (string $label, string $value, bool $certificate = false) => ['label' => $label, 'value' => $value, 'on_certificate' => $certificate];
            $details = [
                $row('Name of Activity', trim((string) $c->summary) ?: $c->title, true),
                $row('Initial Validation Number', self::INITIAL, true),
                $row('Re-Validation Number', self::REVALIDATION, true),
                $row('Date of Re-Validation', '08 October 2026'),
                $row('CPD Validity Period', 'Validation Period 1 year (s)'),
                $row('CPD Validity Dates', '08 October 2026 – 08 October 2027'),
                $row('Category of Activity', 'PPPI'),
                $row('Maximum CPD Points Awarded', '0.5 Credits'),
            ];
            DB::table('courses')->where('id', $c->id)->update([
                'cpd_details' => json_encode($details, JSON_UNESCAPED_UNICODE),
                'cpd_credits' => self::CREDITS,
                'cpd_activity_code' => self::REVALIDATION,
                'description' => $this->withoutOldTable((string) $c->description),
                'updated_at' => now(),
            ]);
            DB::table('cpd_entries')->where('course_id', $c->id)->where('source', 'course')->update(['credits' => self::CREDITS]);
            // issued certificates show the new details: their PDF is made again the next time it is opened
            DB::table('certificates')->where('course_id', $c->id)->update(['cpd_credits' => self::CREDITS, 'pdf_path' => null]);
        }

        // a bundle's CPD credits are those of its programmes
        foreach (DB::table('courses')->where('format', 'bundle')->whereNull('deleted_at')->pluck('id') as $bundle) {
            $children = DB::table('bundle_course')->where('bundle_id', $bundle)->pluck('course_id');
            if ($children->isNotEmpty() && DB::table('courses')->whereIn('id', $children)->where('cpd_activity_code', self::REVALIDATION)->exists()) {
                DB::table('courses')->where('id', $bundle)->update(['cpd_credits' => DB::table('courses')->whereIn('id', $children)->sum('cpd_credits')]);
                DB::table('certificates')->where('course_id', $bundle)->update(['pdf_path' => null]);
            }
        }

        // the standard certificate design gains the details marked "show on certificate" (empty for other programmes)
        $default = DB::table('certificate_templates')->where('is_default', true)->first();
        if ($default) {
            $fields = json_decode((string) $default->fields, true) ?: [];
            if (! in_array('cpd_details', array_column($fields, 'key'), true)) {
                $fields[] = ['key' => 'cpd_details', 'x' => 50, 'y' => 61.5, 'font_size' => 8, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 80];
                DB::table('certificate_templates')->where('id', $default->id)->update(['fields' => json_encode($fields)]);
            }
        }
    }

    /** Removes the old CPD table (with the CPDOD/ACPM reference or the combined validation number); the table is now kept separately. */
    private function withoutOldTable(string $html): string
    {
        $out = preg_replace_callback('~(<div[^>]*>\s*)?<table\b.*?</table>(\s*</div>)?~is', fn ($m) => preg_match('/CPD activity code|Validation Number|Validated by|CPD Validity/i', $m[0]) ? '' : $m[0], $html);

        return $out ?? $html;
    }

    public function down(): void
    {
        if (Schema::hasColumn('courses', 'cpd_details')) {
            Schema::table('courses', fn (Blueprint $t) => $t->dropColumn('cpd_details'));
        }
    }
};
