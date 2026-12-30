<?php

use App\Models\Candidacy\Track;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\LiveSession;
use App\Services\ProgrammeSessions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;

/**
 * The 2027 Candidate Mentorship Hour, from ACPM's concept paper, calendar and presenter form.
 * The programme starts as a draft for ACPM to check and publish. Everything here is editable in the admin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        // safe to run again: what already exists is kept, anything missing is added
        $data = json_decode((string) file_get_contents(database_path('data/mentorship-presenter-form.json')), true);
        $form = FormDefinition::where('slug', $data['slug'])->first() ?? FormDefinition::create($data);
        $calendar = json_decode((string) file_get_contents(database_path('data/mentorship-hour-2027.json')), true);

        $course = Course::withTrashed()->where('slug', 'candidate-mentorship-hour')->first() ?? Course::create([
            'title' => 'Candidate Mentorship Hour',
            'slug' => 'candidate-mentorship-hour',
            'summary' => 'An industry-led programme for candidates in the built environment, preparing you for the transition from candidacy to professional practice. Tuesdays, 13h00–15h00 SAST, 2 February to 2 November 2027.',
            'description' => implode("\n", [
                '<p>The ACPM 2027 Candidate Mentorship Hour is an industry-led professional development initiative designed to prepare candidates for the transition from candidacy to professional practice. Becoming a professional involves more than technical knowledge, workplace experience or a period of candidacy: it requires a shift in professional judgement, accountability, decision-making and conduct.</p>',
                '<p>Each session brings you into direct conversation with experienced industry leaders, registered professionals, project practitioners and specialists. Presenters draw on their own professional journeys, using real-world examples, project scenarios, lessons learned and interactive discussion. You are encouraged to question, challenge, discuss and relate the insights to your own work and your Individual Development Plan (IDP).</p>',
                '<h3>How it works</h3>',
                '<ul><li>37 sessions on scheduled Tuesdays, 13h00–15h00 SAST, online.</li><li>Mentorship discussions and practical masterclasses across Construction Project Management, Construction Management, Property Development and Infrastructure.</li><li>Each session: topic framing, the presenter\'s practical context, professional expectations and lessons learned, a further case or specialist perspective, interactive candidate engagement, and key takeaways for your IDP.</li></ul>',
                '<h3>This is not a certificate-collection journey</h3>',
                '<p>The Mentorship Hour is a candidate development programme. Candidates do not receive certificates for attendance, participation or completion. Its value lies in practical insight, candid professional conversations, applied learning, stronger judgement and your growing readiness for professional practice.</p>',
            ]),
            'format' => 'mentorship',
            'access_mode' => 'free',
            'price_cents' => 0,
            'cpd_credits' => 0,
            'duration_label' => '37 Tuesdays · 13h00–15h00 SAST',
            'linear_progression' => false,
            'certificate_enabled' => false,
            'status' => 'draft',
            'learning_outcomes' => [
                'Understand the difference between candidate-level tasks and professional-level responsibility.',
                'Gain insight into the practical expectations, judgement and accountability required in professional practice.',
                'Relate technical and professional knowledge to real project decisions and outcomes.',
                'Engage directly with experienced practitioners and learn from practical examples and lessons.',
                'Identify and articulate your own development gaps and take purposeful steps to address them.',
                'Be better prepared to explain your work, decisions, contribution and learning as you progress towards professional registration.',
            ],
            'session_settings' => array_merge(ProgrammeSessions::DEFAULTS, [
                'enabled' => true,
                'presenter_form_id' => $form->id,
                'presenter_letter' => ProgrammeSessions::LETTER,
                'presenter_intro' => implode("\n", [
                    '<h2>Share your experience with the next generation of professionals</h2>',
                    '<p>Presenters share practical experience, real project examples, professional judgement and lessons learned, and engage directly with candidates. The emphasis is on learning from experience, not on prepared presentations alone.</p>',
                    '<h3>What we ask of presenters</h3>',
                    '<ul><li>Share practical examples drawn from projects, professional assignments and leadership responsibilities.</li><li>Explain the context and constraints in which decisions were made.</li><li>Discuss challenges, mistakes, lessons learned and how difficult situations were resolved.</li><li>Describe the difference between the candidate\'s role in a task and the judgement or accountability expected of the responsible professional.</li><li>Engage with candidate questions and invite discussion rather than delivering a one-way lecture.</li><li>Do not disclose confidential employer, client, project or personal information; anonymise case examples.</li></ul>',
                    '<h3>The two-hour format</h3>',
                    '<p>Each Tuesday slot is two hours, 13h00–15h00 SAST, with two linked one-hour topics. You may present both hours, one hour, or share the session with a co-presenter.</p>',
                    '<h3>What you need for the application</h3>',
                    '<ul><li>Your professional designation and registration details.</li><li>A biography of no more than 250 words and a recent professional head-and-shoulders photograph (JPG or PNG).</li><li>Your chosen date and topic, or a topic you propose.</li><li>A short session overview, the value for candidates, and the practical examples you will share.</li><li>Your preferred arrangement and, if sharing, your co-presenter\'s details.</li><li>Your slides or material, if available.</li></ul>',
                    '<h3>Recordings and materials</h3>',
                    '<p>Sessions are recorded and hosted on the ACPM Training Hub. Candidates view recordings and presenter material online only; nothing is downloadable.</p>',
                ]),
                'reserve_topics' => collect($calendar['reserve'])->map(fn ($r) => ['practice_area' => $r['practice_area'], 'topic_one' => $r['topic_one'], 'topic_two' => $r['topic_two']])->all(),
            ]),
        ]);

        // tracks are numbered "Track 3" or "3"
        $track = fn (string $n) => Track::whereIn('number', [$n, 'Track '.$n])->value('id');
        $tracks = ['3' => $track('3'), '4' => $track('4')];
        foreach ($course->liveSessions()->exists() ? [] : $calendar['sessions'] as $row) {
            $start = Carbon::parse($row['date'].' 13:00', 'Africa/Johannesburg');
            LiveSession::create([
                'course_id' => $course->id,
                'title' => 'Mentorship Hour: '.$row['topic_one'].' / '.$row['topic_two'],
                'starts_at' => $start, 'ends_at' => $start->clone()->addHours(2),
                'venue' => 'Online', 'cpd_credits' => 0, 'status' => 'scheduled',
                'topic_one' => $row['topic_one'], 'topic_two' => $row['topic_two'],
                'practice_area' => $row['practice_area'], 'session_type' => $row['session_type'],
                'application' => $row['application'], 'lead_profile' => $row['lead_profile'], 'co_profile' => $row['co_profile'],
                'cpd_mapping' => $row['cpd_mapping'],
                'candidacy_track_id' => $tracks[$row['track']] ?? null,
            ]);
        }
    }

    public function down(): void
    {
        // the programme, its sessions and the form are kept: ACPM may have added presenters, registrations or answers
    }
};
