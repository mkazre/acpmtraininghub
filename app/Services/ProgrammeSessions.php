<?php

namespace App\Services;

use App\Models\Candidacy\Session as CandidacySession;
use App\Models\Candidate;
use App\Models\CandidateSessionAttendance;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\Lesson;
use App\Models\LiveSession;
use App\Models\SessionAttendance;
use App\Models\SessionPresenter;
use App\Models\SessionRegistration;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\CertificateSigner;
use App\Support\FormEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Programmes delivered as scheduled sessions, such as the Candidate Mentorship Hour.
 * Every rule here reads the programme's own settings, which ACPM changes on the programme's "Sessions" tab.
 */
class ProgrammeSessions
{
    /** The settings a programme starts with. */
    public const DEFAULTS = [
        'enabled' => false,                 // show the sessions list on the programme page
        'registration' => 'once',           // once: one registration covers every session; pick: register once, then choose sessions; each: register per session
        'recordings' => 'members',          // registered, members, nobody
        'recording_grades' => [],           // when not empty, only these membership grades
        'recordings_for_candidates' => false, // also Structured Candidacy candidates who are not members
        'recordings_view_only' => true,     // slides and files of recordings are viewed online, never downloaded
        'join_minutes_before' => 30,
        'show_presenters' => true,
        'presenter_form_id' => null,
        'hold_on_apply' => true,            // an application holds the hour while ACPM reviews it, first come first served
        'presenter_intro' => null,          // text on the presenter information page
        'presenter_cpd' => 0,
        'presenter_certificates' => true,
        'presenter_certificate_template_id' => null,
        'presenter_letter' => null,         // the contribution letter; null uses LETTER
        'candidacy_link' => true,           // sessions with a candidacy track also show in candidates' Learning tab
        'reserve_topics' => [],
    ];

    /** The contribution letter until ACPM writes its own on the programme's Sessions tab. Bracketed text is for ACPM to replace. */
    public const LETTER = "Dear {name}\n\nThank you for your contribution to the {programme} in {year}. This letter confirms that you presented the following sessions:\n\n{sessions}\n\n[ACPM to add any wording about CPD or recognition here.]\n\nYours sincerely\n\n[Name and position of the ACPM signatory]\nAssociation of Construction Project Managers";

    public const REGISTRATION = [
        'once' => 'Register once for the whole programme',
        'pick' => 'Register once, then choose the sessions to attend',
        'each' => 'Register separately for each session',
    ];

    public const RECORDINGS = [
        'registered' => 'Everyone registered for the programme',
        'members' => 'Active ACPM members only',
        'nobody' => 'Nobody (do not show recordings)',
    ];

    public const SLOTS = ['both' => 'Both hours (13h00–15h00)', 'first' => 'First hour (13h00–14h00)', 'second' => 'Second hour (14h00–15h00)'];

    public function __construct(protected EnrolmentService $enrolments) {}

    public static function settings(?Course $course): array
    {
        return array_merge(self::DEFAULTS, (array) ($course?->session_settings ?? []));
    }

    public static function setting(?Course $course, string $key): mixed
    {
        return self::settings($course)[$key] ?? null;
    }

    // ── Sessions and availability ──────────────────────

    /** Scheduled sessions of a programme, upcoming first or past first. */
    public function upcoming(Course $course): Collection
    {
        return $course->liveSessions()->where('status', '!=', 'cancelled')->where('starts_at', '>=', now()->startOfDay())->with(['presenters', 'lesson'])->get();
    }

    public function past(Course $course): Collection
    {
        return $course->liveSessions()->where('status', '!=', 'cancelled')->where('starts_at', '<', now()->startOfDay())->with(['presenters', 'lesson'])->reorder('starts_at', 'desc')->get();
    }

    /** Which hours of a session already have a confirmed presenter. */
    public function taken(LiveSession $s): array
    {
        $holding = self::setting($s->course, 'hold_on_apply') ? ['pending', 'confirmed', 'delivered'] : ['confirmed', 'delivered'];
        $slots = $s->presenters->whereIn('status', $holding)->pluck('slot')->all();
        $first = in_array('both', $slots, true) || in_array('first', $slots, true);
        $second = in_array('both', $slots, true) || in_array('second', $slots, true);

        return ['first' => $first, 'second' => $second, 'full' => $first && $second];
    }

    public function availabilityLabel(LiveSession $s): string
    {
        $t = $this->taken($s);

        return match (true) {
            ! $s->accepts_presenters || $t['full'] => 'Taken',
            $t['first'] => 'Second hour open',
            $t['second'] => 'First hour open',
            default => 'Open',
        };
    }

    public static function choiceLabel(LiveSession $s): string
    {
        return $s->starts_at->format('D j M Y').' · '.collect([$s->topic_one, $s->topic_two])->filter()->implode(' / ') ?: $s->title;
    }

    /**
     * The choices of a "Programme sessions" form field: open sessions of the chosen programme, and its reserve topics.
     *
     * @return array<string, array{date: ?string, topics: array, area: ?string, state: string, open: bool}>
     */
    public function choices(array $item): array
    {
        $course = Course::where('slug', (string) ($item['course'] ?? ''))->first();
        if (! $course) {
            return [];
        }
        $out = [];
        foreach ($course->liveSessions()->where('status', 'scheduled')->where('starts_at', '>', now())->with('presenters')->get() as $s) {
            $state = $this->availabilityLabel($s);
            if ($state === 'Taken' && empty($item['show_taken'])) {
                continue;
            }
            $out[self::choiceLabel($s)] = ['date' => $s->starts_at->format('D j M Y'), 'topics' => array_filter([$s->topic_one, $s->topic_two]), 'area' => $s->practice_area, 'state' => $state, 'open' => $state !== 'Taken', 'session_id' => $s->id];
        }
        if (! empty($item['include_reserve'])) {
            foreach ((array) self::setting($course, 'reserve_topics') as $r) {
                $topics = array_values(array_filter([$r['topic_one'] ?? null, $r['topic_two'] ?? null]));
                if ($topics) {
                    $out['Unscheduled topic · '.implode(' / ', $topics)] = ['date' => null, 'topics' => $topics, 'area' => $r['practice_area'] ?? null, 'state' => 'Reserve topic', 'open' => true, 'session_id' => null];
                }
            }
        }

        return $out;
    }

    /** The session a chosen label points to, for allocating a presenter. */
    public function sessionFromChoice(Course $course, string $label): ?LiveSession
    {
        return $course->liveSessions()->get()->first(fn ($s) => self::choiceLabel($s) === $label);
    }

    // ── Registration and access ────────────────────────

    public function isEnrolled(?User $user, Course $course): bool
    {
        return (bool) ($user && $this->enrolments->enrolment($user, $course)?->isActive());
    }

    /** Whether this person may join this session live. */
    public function isRegisteredFor(?User $user, LiveSession $s): bool
    {
        if (! $user || ! $s->course) {
            return false;
        }
        if ($user->hasAnyRole(['admin', 'editor', 'facilitator']) || $s->presenters->contains('user_id', $user->id)) {
            return true;
        }
        $enrolled = $this->isEnrolled($user, $s->course);

        return self::setting($s->course, 'registration') === 'once'
            ? $enrolled
            : $enrolled && SessionRegistration::where('live_session_id', $s->id)->where('user_id', $user->id)->exists();
    }

    public function register(User $user, LiveSession $s): void
    {
        SessionRegistration::firstOrCreate(['live_session_id' => $s->id, 'user_id' => $user->id]);
    }

    public function unregister(User $user, LiveSession $s): void
    {
        SessionRegistration::where('live_session_id', $s->id)->where('user_id', $user->id)->delete();
    }

    public function canJoinNow(?User $user, LiveSession $s): bool
    {
        $before = (int) self::setting($s->course, 'join_minutes_before');

        return $s->join_url && $this->isRegisteredFor($user, $s) && now()->gte($s->starts_at->clone()->subMinutes($before)) && now()->lte(($s->ends_at ?? $s->starts_at->clone()->addHours(2))->clone()->addMinutes(30));
    }

    /** Whether this person may watch a past session's recording and slides. A reason is given when not. */
    public function recordingAccess(?User $user, LiveSession $s): array
    {
        $course = $s->course;
        $rule = self::setting($course, 'recordings');
        if ($rule === 'nobody') {
            return [false, 'Recordings are not available for this programme.'];
        }
        if (! $s->lesson_id) {
            return [false, 'The recording is not available yet.'];
        }
        if ($s->starts_at->isFuture()) {
            return [false, 'The recording becomes available after the session.'];
        }
        if (! $user) {
            return [false, $rule === 'members' ? 'Recordings are for ACPM members. Sign in to watch.' : 'Sign in to watch the recording.'];
        }
        if ($user->hasAnyRole(['admin', 'editor', 'facilitator']) || $s->presenters->contains('user_id', $user->id)) {
            return [true, null];
        }
        if ($rule === 'registered') {
            return $this->isEnrolled($user, $course) ? [true, null] : [false, 'Register for the programme to watch the recordings.'];
        }
        if ($this->isQualifyingMember($user, (array) self::setting($course, 'recording_grades'))) {
            return [true, null];
        }
        if (self::setting($course, 'recordings_for_candidates') && Candidate::where('user_id', $user->id)->where('status', 'open')->exists()) {
            return [true, null];
        }

        return [false, 'Recordings of past sessions are for active ACPM members.'];
    }

    /**
     * For a lesson holding a session recording: whether this person may open it, and why not.
     * Null for ordinary lessons, which follow the usual enrolment rules.
     */
    public function lessonGate(?User $user, Lesson $lesson): ?array
    {
        $session = $this->sessionForLesson($lesson);

        return $session ? $this->recordingAccess($user, $session) : null;
    }

    /** Whether a recording lesson's files are view only, never downloaded. */
    public function recordingsViewOnly(Lesson $lesson): bool
    {
        $session = $this->sessionForLesson($lesson);

        return $session && self::setting($session->course, 'recordings_view_only');
    }

    /** The lesson that holds a session's recording, when the lesson is one. Null for ordinary lessons. */
    public function sessionForLesson(Lesson $lesson): ?LiveSession
    {
        return LiveSession::with(['course', 'presenters'])->where('lesson_id', $lesson->id)->first();
    }

    public function isQualifyingMember(User $user, array $grades): bool
    {
        if (! $user->is_member) {
            return false;
        }
        $grades = array_values(array_filter(array_map(fn ($g) => mb_strtolower(trim((string) $g)), $grades)));

        return ! $grades || in_array(mb_strtolower(trim((string) $user->membership_grade)), $grades, true);
    }

    // ── Who may send a form ────────────────────────────

    /** A form's "who may send it" rule. Null when the person may; otherwise the reason. */
    public function formRefusal(FormDefinition $form, ?User $user): ?string
    {
        $rule = (array) ($form->settings['eligibility'] ?? []);
        $who = $rule['who'] ?? 'anyone';
        if ($who === 'anyone') {
            return null;
        }
        $message = trim((string) ($rule['message'] ?? '')) ?: 'This form is only for ACPM members.';
        if (! $user) {
            return $message;
        }
        if ($who === 'signed_in' || $user->hasAnyRole(['admin', 'editor'])) {
            return null;
        }
        if (! empty($rule['committee']) && $user->is_committee) {
            return null;
        }

        return $this->isQualifyingMember($user, (array) ($rule['grades'] ?? [])) ? null : $message;
    }

    // ── Recordings ─────────────────────────────────────

    /** The lesson that holds a session's recording and slides, made on first use in a "Past session recordings" module. */
    public function recordingLesson(LiveSession $s): Lesson
    {
        if ($s->lesson) {
            return $s->lesson;
        }
        $section = CourseSection::firstOrCreate(['course_id' => $s->course_id, 'title' => 'Past session recordings'], ['sort' => 999]);
        $title = $s->starts_at->format('j M Y').' · '.(collect([$s->topic_one, $s->topic_two])->filter()->implode(' / ') ?: $s->title);
        $slug = Str::limit(Str::slug($title), 180, '');
        $base = $slug;
        $i = 2;
        while (Lesson::where('course_id', $s->course_id)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }
        $lesson = Lesson::create(['course_id' => $s->course_id, 'section_id' => $section->id, 'title' => $title, 'slug' => $slug,
            'body' => $s->description, 'sort' => (int) $s->starts_at->format('U')]);
        $s->forceFill(['lesson_id' => $lesson->id])->save();

        return $lesson;
    }

    // ── Presenters ─────────────────────────────────────

    /** Prefilled presenter details from a presenter form submission. */
    public function presenterFromSubmission(FormSubmission $sub): array
    {
        $d = (array) $sub->data;
        $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $d[$k] ?? null)->first(fn ($v) => is_string($v) && trim($v) !== '');
        $photoId = collect((array) ($d['photo'] ?? []))->first();

        return [
            'user_id' => $sub->user_id,
            'form_submission_id' => $sub->id,
            'name' => $pick(['full_name']) ?? $sub->user?->name ?? '',
            'designation' => $pick(['designation']),
            'organisation' => collect([$pick(['position']), $pick(['organisation'])])->filter()->implode(', ') ?: null,
            'email' => $pick(['email']) ?? $sub->user?->email,
            'bio' => $pick(['biography']),
            'photo_path' => $photoId ? (((array) $sub->files)[$photoId]['path'] ?? null) : null,
            'show_publicly' => ($d['consent_profile'] ?? null) === 'Yes',
            'slot' => match (true) {
                str_starts_with((string) ($d['arrangement'] ?? ''), 'Option B') => 'first',
                str_starts_with((string) ($d['arrangement'] ?? ''), 'Option C') => 'second',
                str_starts_with((string) ($d['arrangement'] ?? ''), 'Option E') => str_starts_with((string) ($d['one_hour_slot'] ?? ''), '14') ? 'second' : 'first',
                default => 'both',
            },
        ];
    }

    /**
     * A presenter application books the chosen hours as "awaiting review", first come first served.
     * Only forms chosen as a programme's presenter form do this. Unscheduled topics stay on the application for ACPM to place.
     */
    public function received(FormSubmission $sub): void
    {
        $form = $sub->form;
        $courses = Course::whereNotNull('session_settings')->get()->filter(fn ($c) => (int) self::setting($c, 'presenter_form_id') === (int) $form?->id);
        if ($courses->isEmpty()) {
            return;
        }
        $base = $this->presenterFromSubmission($sub);
        foreach (FormEngine::items($form) as $item) {
            if (($item['type'] ?? '') !== 'sessions' || empty($item['name'])) {
                continue;
            }
            $course = $courses->firstWhere('slug', $item['course'] ?? null);
            foreach ($course ? (array) ($sub->data[$item['name']] ?? []) : [] as $label) {
                $session = $this->sessionFromChoice($course, (string) $label);
                if (! $session) {
                    continue;
                }
                $t = $this->taken($session->load('presenters'));
                $slot = match (true) {
                    $base['slot'] === 'both' && ($t['first'] xor $t['second']) => $t['first'] ? 'second' : 'first', // half taken: they get the open hour
                    default => $base['slot'],
                };
                SessionPresenter::firstOrCreate(['live_session_id' => $session->id, 'form_submission_id' => $sub->id],
                    $base + ['slot' => $slot, 'status' => 'pending', 'topic' => match ($slot) {
                        'first' => $session->topic_one, 'second' => $session->topic_two, default => null
                    }]);
            }
        }
    }

    /** A certificate for a presenter who delivered a session. Candidates never get one for this programme. */
    public function presenterCertificate(SessionPresenter $p): Certificate
    {
        $s = $p->session;
        $course = $s->course;
        if ($p->certificate && ! $p->certificate->revoked_at) {
            return $p->certificate;
        }
        $service = app(CertificateService::class);
        $topic = $p->topic ?: match ($p->slot) {
            'first' => $s->topic_one,
            'second' => $s->topic_two,
            default => collect([$s->topic_one, $s->topic_two])->filter()->implode(' and '),
        };
        $certificate = Certificate::create([
            'user_id' => $p->user_id, 'course_id' => $course->id, 'number' => $service->nextNumber(), 'recipient_name' => $p->name,
            'course_title' => 'Presenter: '.($topic ?: $s->title).' · '.$course->title,
            'cpd_credits' => (float) self::setting($course, 'presenter_cpd'),
            'issued_at' => $s->starts_at,
            'certificate_template_id' => self::setting($course, 'presenter_certificate_template_id') ?: CertificateTemplate::where('is_default', true)->value('id'),
            'details' => ['topics' => [['title' => $course->title, 'topic' => $topic.' ('.$s->starts_at->format('j F Y').')', 'code' => null, 'cpd' => 0]], 'presenter' => true],
        ]);
        $service->render($certificate);
        $signed = app(CertificateSigner::class)->sign($certificate, $certificate->pdf_path);
        $certificate->update(['privyseal_id' => $signed['id'], 'privyseal_status' => $signed['status'], 'verify_url' => $signed['verify_url']]);
        $p->forceFill(['certificate_id' => $certificate->id])->save();

        return $certificate;
    }

    /** Sessions a person delivered, for the contribution letter. */
    public function delivered(string $email, ?int $userId, ?int $year = null): Collection
    {
        return SessionPresenter::with('session.course')->where('status', 'delivered')
            ->where(fn ($q) => $q->when($userId, fn ($w) => $w->where('user_id', $userId))->orWhere('email', $email))
            ->whereHas('session', fn ($q) => $q->when($year, fn ($w) => $w->whereYear('starts_at', $year)))
            ->get()->sortBy(fn ($p) => $p->session->starts_at)->values();
    }

    // ── The Structured Candidacy link ──────────────────

    /** Sessions with a candidacy track also appear in candidates' Learning tab, kept in step with the programme. */
    public function syncCandidacy(LiveSession $s): void
    {
        $linked = CandidacySession::where('live_session_id', $s->id)->first();
        $wanted = $s->candidacy_track_id && $s->course && self::setting($s->course, 'candidacy_link');
        if (! $wanted) {
            $linked?->update(['status' => 'draft']);

            return;
        }
        ($linked ?? new CandidacySession(['live_session_id' => $s->id]))->fill([
            'track_id' => $s->candidacy_track_id,
            'title' => collect([$s->topic_one, $s->topic_two])->filter()->implode(' / ') ?: $s->title,
            'value_chain' => $s->practice_area,
            'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at,
            'location' => 'Online · '.$s->course->title,
            'description' => $s->description,
            'exercise' => $s->application,
            'status' => $s->status === 'cancelled' ? 'cancelled' : ($s->course->status === 'published' ? 'published' : 'draft'),
        ])->save();
    }

    /** Attendance marked on the programme counts on the candidate's case too. */
    public function syncAttendance(SessionAttendance $a): void
    {
        $linked = CandidacySession::where('live_session_id', $a->live_session_id)->first();
        $candidate = Candidate::where('user_id', $a->user_id)->first();
        if (! $linked || ! $candidate) {
            return;
        }
        CandidateSessionAttendance::updateOrCreate(['session_id' => $linked->id, 'candidate_id' => $candidate->id], ['status' => $a->attended ? 'attended' : 'absent']);
    }
}
