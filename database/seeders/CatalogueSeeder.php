<?php

namespace Database\Seeders;

use App\Models\Badge;
use App\Models\CertificateTemplate;
use App\Models\CourseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogueSeeder extends Seeder
{
    /** The nine programme categories, in the order of the approved header dropdown. */
    public const CATEGORIES = [
        'Construction Industry Conversations',
        'ACPM Masterclasses',
        'ACPM Summits',
        'Free CPD Activities',
        'Research, Insights & Publications',
        'Structured Candidacy Programme',
        'Professional & Leadership Development',
        'Construction & Project Management Practice',
        'CPD Bundles & Learning Pathways',
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $i => $name) {
            CourseCategory::updateOrCreate(['slug' => Str::slug(str_replace('&', 'and', $name))], ['name' => $name, 'sort' => $i + 1]);
        }

        CertificateTemplate::firstOrCreate(['name' => 'ACPM default'], [
            'orientation' => 'landscape',
            'fields' => CertificateTemplate::defaultFields(),
            'is_default' => true,
        ]);

        $badges = [
            ['First step', 'first-step', 'first_lesson', 1, 'star', 'Completed your first lesson.'],
            ['Programme graduate', 'programme-graduate', 'courses_completed', 1, 'trophy', 'Completed a full programme.'],
            ['Lifelong learner', 'lifelong-learner', 'courses_completed', 5, 'book', 'Completed five programmes.'],
            ['CPD on track', 'cpd-on-track', 'cpd_credits', 10, 'target', 'Earned 10 CPD credits this cycle.'],
            ['CPD complete', 'cpd-complete', 'cpd_credits', 25, 'medal', 'Reached the annual CPD target.'],
            ['On a roll', 'on-a-roll', 'streak_days', 3, 'flame', 'Learned three days in a row.'],
            ['Perfect score', 'perfect-score', 'quiz_perfect', 1, 'star', 'Scored 100% on a quiz.'],
            ['Peer reviewer', 'peer-reviewer', 'reviews', 1, 'chat', 'Reviewed a programme.'],
        ];
        foreach ($badges as [$name, $slug, $rule, $t, $icon, $desc]) {
            Badge::updateOrCreate(['slug' => $slug], ['name' => $name, 'rule' => $rule, 'threshold' => $t, 'icon' => $icon, 'description' => $desc]);
        }
    }
}
