<?php

namespace App\Http\Controllers;

use App\Models\Enrolment;
use App\Models\Group;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Services\EnrolmentService;
use App\Support\AlertHooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class GroupLeaderController extends Controller
{
    protected function authorizeGroup(Request $request, Group $group): void
    {
        abort_unless($request->user()->hasRole('admin') || $group->leaders()->whereKey($request->user()->id)->exists(), 403);
    }

    public function index(Request $request)
    {
        $groups = $request->user()->ledGroups()->withCount('members')->with('courses')->get();
        if ($groups->count() === 1) {
            return redirect()->route('team.show', $groups->first());
        }

        return view('team.index', ['groups' => $groups]);
    }

    public function show(Request $request, Group $group)
    {
        $this->authorizeGroup($request, $group);
        $group->load(['courses', 'members']);
        $courseIds = $group->courses->pluck('id');
        $enrolments = Enrolment::whereIn('user_id', $group->members->pluck('id'))->whereIn('course_id', $courseIds)->get()->groupBy('user_id');

        return view('team.show', [
            'group' => $group,
            'enrolments' => $enrolments,
            'seatsUsed' => $group->members->count(),
        ]);
    }

    public function addMember(Request $request, Group $group, EnrolmentService $enrol)
    {
        $this->authorizeGroup($request, $group);
        $data = $request->validate(['emails' => 'required|string|max:5000']);
        $emails = collect(preg_split('/[\s,;]+/', $data['emails']))->map(fn ($e) => strtolower(trim($e)))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique();

        $added = 0;
        $tell = fn (int $n) => $n && AlertHooks::raise('team_added', $request->user()->name.' added '.$n.' '.Str::plural('person', $n).' to '.$group->name, [$emails->take($n)->implode(', ')], url('/admin/groups/'.$group->id.'/edit'));
        foreach ($emails as $email) {
            if ($group->seats && $group->members()->count() >= $group->seats) {
                $tell($added);

                return back()->with('warning', 'All '.$group->seats.' seats are assigned. '.$added.' added.');
            }
            $user = User::firstOrCreate(['email' => $email], ['name' => Str::before($email, '@'), 'password' => Hash::make(Str::random(32))]);
            if ($user->wasRecentlyCreated) {
                $user->assignRole('learner');
                Password::sendResetLink(['email' => $email]);
            }
            $group->members()->syncWithoutDetaching([$user->id]);
            foreach ($group->courses as $course) {
                $enrol->enrol($user, $course, 'group', ['group_id' => $group->id]);
            }
            $user->notify(new LmsNotification('group_added', [
                'subject' => 'You have been given access to the ACPM Training Hub',
                'heading' => 'Welcome to '.$group->name,
                'lines' => [$request->user()->name.' has assigned you a seat for: '.$group->courses->pluck('title')->implode(', ').'.', $user->wasRecentlyCreated ? 'We have also emailed you a link to set your password.' : null],
                'action' => ['Go to My learning', route('my-learning')],
            ]));
            $added++;
        }

        $tell($added);

        return back()->with('success', $added.' '.Str::plural('member', $added).' added and enrolled.');
    }

    public function removeMember(Request $request, Group $group, User $user)
    {
        $this->authorizeGroup($request, $group);
        $group->members()->detach($user->id);
        Enrolment::where('user_id', $user->id)->where('group_id', $group->id)->whereNull('completed_at')->delete();

        return back()->with('success', $user->name.' was removed and their seat freed up.');
    }

    public function export(Request $request, Group $group)
    {
        $this->authorizeGroup($request, $group);
        $group->load(['courses', 'members']);
        $rows = [['Name', 'Email', 'Programme', 'Progress %', 'Status', 'Completed', 'Certificate']];
        foreach ($group->members as $m) {
            foreach ($group->courses as $c) {
                $e = Enrolment::where('user_id', $m->id)->where('course_id', $c->id)->first();
                $cert = $m->certificates()->where('course_id', $c->id)->value('number');
                $rows[] = [$m->name, $m->email, $c->title, $e?->progress_percent ?? 0, $e?->status_label ?? 'Not enrolled', $e?->completed_at?->format('Y-m-d') ?? '', $cert ?? ''];
            }
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, Str::slug($group->name).'-progress.csv', ['Content-Type' => 'text/csv']);
    }
}
