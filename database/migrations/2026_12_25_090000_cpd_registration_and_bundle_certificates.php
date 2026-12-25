<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Form settings and a form to fill in before enrolling, the CPD activity code of each programme,
 * the topic line of each programme in a bundle, and a certificate design for bundles. Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('form_definitions', 'settings')) {
            Schema::table('form_definitions', fn (Blueprint $t) => $t->json('settings')->nullable()); // steps, accounts, remembering answers, rules after sending
        }
        if (! Schema::hasColumn('courses', 'enrol_form_id')) {
            Schema::table('courses', fn (Blueprint $t) => $t->foreignId('enrol_form_id')->nullable()->constrained('form_definitions')->nullOnDelete());
        }
        if (! Schema::hasColumn('courses', 'cpd_activity_code')) {
            Schema::table('courses', fn (Blueprint $t) => $t->string('cpd_activity_code', 120)->nullable()->after('cpd_credits'));
            // the CIC course file put the code in the description's table
            foreach (DB::table('courses')->where('description', 'like', '%CPD activity code%')->get(['id', 'description']) as $c) {
                if (preg_match('~CPD activity code</strong></td><td>([^<]+)</td>~', (string) $c->description, $m)) {
                    DB::table('courses')->where('id', $c->id)->update(['cpd_activity_code' => html_entity_decode(trim($m[1]))]);
                }
            }
        }
        if (! Schema::hasColumn('bundle_course', 'label')) {
            Schema::table('bundle_course', fn (Blueprint $t) => $t->string('label', 300)->nullable()); // the topic as the bundle's certificate lists it
        }
        if (! Schema::hasColumn('certificates', 'details')) {
            Schema::table('certificates', fn (Blueprint $t) => $t->json('details')->nullable()); // a bundle's topics, as they were when issued
        }
        if (! DB::table('certificate_templates')->where('name', 'Bundle certificate')->exists()) {
            $f = fn (string $key, float $y, float $size, string $weight = '400', string $color = '#12263F', array $extra = []) => $extra + ['key' => $key, 'x' => 50, 'y' => $y, 'font_size' => $size, 'font_weight' => $weight, 'color' => $color, 'align' => 'center', 'width' => 80];
            DB::table('certificate_templates')->insert([
                'name' => 'Bundle certificate', 'orientation' => 'landscape', 'is_default' => false, 'created_at' => now(), 'updated_at' => now(),
                'fields' => json_encode([
                    $f('static_text', 21, 15, '700', '#A29061', ['text' => 'CERTIFICATE OF COMPLETION']),
                    $f('static_text', 27, 11, '400', '#4A5A6E', ['text' => 'This certifies that']),
                    $f('recipient_name', 31.5, 26, '700', '#012D6B'),
                    $f('static_text', 40, 11, '400', '#4A5A6E', ['text' => 'has successfully completed']),
                    $f('course_title', 44.5, 15, '600'),
                    $f('topics', 55, 9, '400', '#12263F', ['align' => 'left', 'x' => 12, 'width' => 76]),
                    $f('cpd_credits', 87, 10.5, '600', '#12263F', ['x' => 20, 'width' => 24]),
                    $f('issued_date', 87, 10.5, '600', '#12263F', ['x' => 44, 'width' => 26]),
                    $f('number', 87, 10.5, '600', '#12263F', ['x' => 70, 'width' => 26]),
                    ['key' => 'qr', 'x' => 91, 'y' => 85, 'size' => 15, 'align' => 'center', 'width' => 10],
                    $f('verify_url', 93, 8, '400', '#4A5A6E', ['width' => 70]),
                ]),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courses', 'enrol_form_id')) {
            Schema::table('courses', fn (Blueprint $t) => $t->dropConstrainedForeignId('enrol_form_id'));
        }
        foreach (['form_definitions' => ['settings'], 'courses' => ['cpd_activity_code'], 'bundle_course' => ['label'], 'certificates' => ['details']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
