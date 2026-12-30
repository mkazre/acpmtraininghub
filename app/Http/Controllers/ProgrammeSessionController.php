<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\LiveSession;
use App\Models\SessionPresenter;
use App\Services\EnrolmentService;
use App\Services\ProgrammeSessions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Registering for scheduled sessions, the presenter information page, presenter photos and contribution letters. */
class ProgrammeSessionController extends Controller
{
    public function __construct(protected ProgrammeSessions $sessions, protected EnrolmentService $enrolments) {}

    /** Takes a place at one session. A free programme enrols the person at the same time. */
    public function register(Request $request, LiveSession $session)
    {
        $course = $session->course;
        abort_unless($course && $course->status === 'published' && ProgrammeSessions::setting($course, 'enabled'), 404);
        abort_if($session->status === 'cancelled' || $session->starts_at->isPast(), 410, 'This session is no longer open.');
        $user = $request->user();
        if (! $this->sessions->isEnrolled($user, $course)) {
            if (! $this->enrolments->canSelfEnrol($user, $course) || $course->enrolForm?->neededFrom($user)) {
                return redirect()->route('courses.enrol', $course);
            }
            $this->enrolments->enrol($user, $course, 'free');
        }
        $this->sessions->register($user, $session);

        return back()->with('success', 'You are registered for '.$session->starts_at->format('l j F').'. Add it to your calendar so you do not miss it.');
    }

    public function unregister(Request $request, LiveSession $session)
    {
        $this->sessions->unregister($request->user(), $session);

        return back()->with('success', 'You are no longer registered for '.$session->starts_at->format('l j F').'.');
    }

    /** What presenters need to know: requirements, format, the topics still open, and the application form. */
    public function presenters(Course $course)
    {
        abort_unless(ProgrammeSessions::setting($course, 'enabled') && ($course->status === 'published' || request()->user()?->hasAnyRole(['admin', 'editor'])), 404);
        $form = FormDefinition::where('is_active', true)->find(ProgrammeSessions::setting($course, 'presenter_form_id'));
        $upcoming = $this->sessions->upcoming($course);

        return view('courses.presenters', [
            'course' => $course,
            'settings' => ProgrammeSessions::settings($course),
            'form' => $form,
            'refusal' => $form ? $this->sessions->formRefusal($form, request()->user()) : null,
            'eligibility' => $form ? (array) ($form->settings['eligibility'] ?? []) : [],
            'upcoming' => $upcoming,
            'sessions' => $this->sessions,
        ]);
    }

    /** A presenter's photo, shown only when they agreed to it. */
    public function photo(SessionPresenter $presenter)
    {
        abort_unless($presenter->show_publicly && $presenter->photo_path && Storage::disk('local')->exists($presenter->photo_path), 404);

        return response(Storage::disk('local')->get($presenter->photo_path), 200, [
            'Content-Type' => Storage::disk('local')->mimeType($presenter->photo_path) ?: 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** A letter confirming the sessions a presenter delivered in the year. For ACPM staff to send. */
    public function letter(SessionPresenter $presenter)
    {
        $presenter->load('session.course');
        $course = $presenter->session->course;
        $year = (int) $presenter->session->starts_at->format('Y');
        $delivered = $this->sessions->delivered((string) $presenter->email, $presenter->user_id, $year);
        $text = (string) (ProgrammeSessions::setting($course, 'presenter_letter') ?: ProgrammeSessions::LETTER);
        $list = $delivered->map(fn ($p) => '• '.$p->session->starts_at->format('j F Y').': '.($p->topic ?: $p->session->topicsLabel()))->implode("\n");
        $body = strtr($text, ['{name}' => $presenter->name, '{programme}' => $course->title, '{year}' => (string) $year, '{sessions}' => $list, '{count}' => (string) $delivered->count()]);

        return Pdf::loadView('courses.presenter-letter', ['presenter' => $presenter, 'course' => $course, 'body' => $body])
            ->setPaper('a4')->stream('ACPM contribution letter '.$presenter->name.'.pdf');
    }
}
