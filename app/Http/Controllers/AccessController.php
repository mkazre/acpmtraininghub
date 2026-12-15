<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\AccessService;
use App\Services\MarketingConsent;
use DomainException;
use Illuminate\Http\Request;

/** Programmes a learner may choose with access from ACPM or tokens from their company, and email preferences. */
class AccessController extends Controller
{
    public function index(Request $request, AccessService $access)
    {
        $user = $request->user();

        return view('account.access', [
            'grants' => $access->grantsFor($user),
            'past' => $user->accessGrants()->with(['uses.course', 'company'])->has('uses')->latest()->get(),
            'mine' => $user->enrolments()->get()->filter(fn ($e) => $e->isActive())->pluck('course_id')->flip(),
        ]);
    }

    public function start(Request $request, Course $course, AccessService $access)
    {
        $user = $request->user();
        $grant = $request->filled('grant') ? $access->grantsFor($user)->firstWhere('id', (int) $request->input('grant')) : $access->grantFor($user, $course);
        try {
            $grant ? $access->start($user, $course, $grant) : throw new DomainException('Your access does not cover this programme any more.');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('courses.show', $course)->with('success', $course->title.' is open. Enjoy!');
    }

    /** Signed link from marketing emails. Opening it changes nothing, because mail scanners open links too. */
    public function preferences(Request $request)
    {
        return view('email-preferences', ['email' => $request->query('email'), 'choice' => $request->query('choice')]);
    }

    public function savePreferences(Request $request, MarketingConsent $consent)
    {
        $consent->set((string) $request->query('email'), $request->query('choice') === 'yes', 'Link in email');

        return $request->has('List-Unsubscribe') ? response('OK') : redirect()->to($request->fullUrl())->with('done', true);
    }
}
