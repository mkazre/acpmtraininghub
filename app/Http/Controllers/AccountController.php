<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use App\Models\Bookmark;
use App\Models\GlueUpMember;
use App\Models\LearningActivity;
use App\Models\LiveSession;
use App\Models\Order;
use App\Services\Memberships;
use App\Support\IdNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $enrolments = $user->enrolments()->with('course.category')->latest('updated_at')->get();
        $courseIds = $enrolments->pluck('course_id');

        $activity = LearningActivity::where('user_id', $user->id)->where('day', '>=', now()->subWeeks(17)->startOfWeek()->toDateString())
            ->pluck('steps_completed', 'day')->mapWithKeys(fn ($v, $k) => [\Illuminate\Support\Carbon::parse($k)->toDateString() => $v]);

        return view('account.dashboard', [
            'user' => $user,
            'inProgress' => $enrolments->whereNull('completed_at')->filter->isActive()->values(),
            'completedCount' => $enrolments->whereNotNull('completed_at')->count(),
            'certificates' => $user->certificates()->whereNull('revoked_at')->latest('issued_at')->limit(5)->get(),
            'certificateCount' => $user->certificates()->whereNull('revoked_at')->count(),
            'cpd' => $user->cpdForCycle(),
            'cpdTarget' => $user->cpdTarget(),
            'sessions' => LiveSession::where('starts_at', '>=', now()->subHours(3))
                ->where(fn ($q) => $q->whereIn('course_id', $courseIds)->orWhereNull('course_id'))
                ->orderBy('starts_at')->limit(3)->get(),
            'streak' => LearningActivity::streak($user->id),
            'activity' => $activity,
            'badges' => $user->badges()->latest('badge_user.awarded_at')->limit(4)->get(),
            'wishlist' => $user->wishlist()->published()->with('category')->limit(3)->get(),
            'teams' => $user->ledGroups()->count(),
            'grants' => app(\App\Services\AccessService::class)->grantsFor($user),
            'invitations' => $user->companyMemberships()->with('company')->where('status', 'invited')->get(),
            'company' => \App\Models\Company::managedBy($user)->first() ?? $user->companyMemberships()->with('company')->where('status', 'active')->first()?->company,
        ]);
    }

    public function certificates(Request $request)
    {
        return view('account.certificates', [
            'certificates' => $request->user()->certificates()->with('course')->latest('issued_at')->paginate(20),
        ]);
    }

    public function cpd(Request $request)
    {
        $user = $request->user();
        $year = (int) $request->query('year', now()->year);

        return view('account.cpd', [
            'year' => $year,
            'entries' => $user->cpdEntries()->where('cycle_year', $year)->latest('awarded_at')->get(),
            'years' => $user->cpdEntries()->distinct()->orderByDesc('cycle_year')->pluck('cycle_year')->push(now()->year)->unique()->sortDesc()->values(),
            'target' => $user->cpdTarget(),
        ]);
    }

    public function cpdPdf(Request $request)
    {
        $user = $request->user();
        $year = (int) $request->query('year', now()->year);
        $logo = public_path('images/acpm-training-hub-logo.png');

        return Pdf::loadView('account.cpd-pdf', [
            'user' => $user,
            'year' => $year,
            'entries' => $user->cpdEntries()->where('cycle_year', $year)->orderBy('awarded_at')->get(),
            'target' => $user->cpdTarget(),
            'idNumber' => Memberships::rules()['id_on_cpd'] ? $user->idNumber() : null,
            'logo' => file_exists($logo) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logo)) : null,
        ])->setPaper('a4')->download('CPD record '.$year.' - '.$user->name.'.pdf');
    }

    public function orders(Request $request)
    {
        return view('account.orders', ['orders' => $request->user()->orders()->with('items')->latest()->paginate(20)]);
    }

    public function order(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return view('account.order', ['order' => $order->load('items.product', 'items.group')]);
    }

    public function invoice(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id || $request->user()->hasRole('admin'), 404);
        abort_unless($order->status !== 'pending', 404);
        if (! $order->invoice_path || ! Storage::disk('local')->exists($order->invoice_path)) {
            app(\App\Services\Commerce\OrderService::class)->generateInvoice($order);
        }

        return Storage::disk('local')->download($order->invoice_path, 'Tax invoice '.($order->invoice_number ?? $order->number).'.pdf');
    }

    public function notes(Request $request)
    {
        $notes = $request->user()->notes()->with(['course', 'notable'])->whereNotNull('body')->where('body', '!=', '')->latest('updated_at')->get()->groupBy('course_id');

        return view('account.notes', ['notes' => $notes]);
    }

    public function saved(Request $request)
    {
        $user = $request->user();

        return view('account.saved', [
            'bookmarks' => Bookmark::with('bookmarkable')->where('user_id', $user->id)->latest()->get()->filter(fn ($b) => $b->bookmarkable),
            'wishlist' => $user->wishlist()->with('category')->get(),
        ]);
    }

    public function achievements(Request $request)
    {
        $user = $request->user();

        return view('account.achievements', [
            'all' => Badge::orderBy('threshold')->get(),
            'owned' => $user->badges()->get()->keyBy('id'),
            'streak' => LearningActivity::streak($user->id),
        ]);
    }

    public function profile(Request $request)
    {
        return view('account.profile', ['user' => $request->user(), 'icalUrl' => route('calendar.feed', $request->user()->icalToken())]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email|max:190|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:40',
            'company' => 'nullable|string|max:120',
            'membership_grade' => 'nullable|string|max:80',
            'member_no' => 'nullable|string|max:40',
            'council' => 'nullable|string|max:120',
            'council_reg_no' => 'nullable|string|max:60',
            'cpd_target' => 'nullable|integer|min:1|max:500',
            'id_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \-]{5,}$/'],
            'avatar' => 'nullable|image|max:2048',
            'marketing_opt_in' => 'nullable|boolean',
            'show_on_leaderboard' => 'nullable|boolean',
        ]);
        if ($request->hasFile('avatar')) {
            $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
        } else {
            unset($data['avatar']);
        }
        // Left empty means unchanged; what ACPM has on the member register can only be corrected by ACPM
        if (filled($data['id_number'] ?? null) && ! ($user->memberRecord && IdNumber::read($user->memberRecord))) {
            $data['id_number'] = IdNumber::clean($data['id_number']);
        } else {
            unset($data['id_number']);
        }
        if ($user->memberRecord) {
            unset($data['membership_grade'], $data['member_no']); // the register decides
        }
        $data['marketing_opt_in'] = $request->boolean('marketing_opt_in');
        $data['show_on_leaderboard'] = $request->boolean('show_on_leaderboard');
        if ($data['email'] !== $user->email) {
            $data['email_verified_at'] = null;
        }
        $user->fill($data)->save();
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('success', 'Your profile has been updated.');
    }

    /** Only the owner gets here: the number is read from the signed-in account. */
    public function idNumber(Request $request)
    {
        return response()->json(['id_number' => $request->user()->idNumber()])->header('Cache-Control', 'no-store');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $request->user()->forceFill(['password' => Hash::make($request->input('password'))])->save();

        return back()->with('success', 'Your password has been changed.');
    }

    public function privacy()
    {
        return view('account.privacy');
    }

    /** POPIA: right of access — download everything we hold. */
    public function exportData(Request $request)
    {
        $u = $request->user()->load(['enrolments.course', 'certificates', 'cpdEntries', 'orders.items', 'quizAttempts.quiz', 'notes', 'reviews']);
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'profile' => $u->only(['first_name', 'last_name', 'email', 'phone', 'company', 'membership_grade', 'member_no', 'council', 'council_reg_no', 'created_at', 'last_login_at']) + ['id_number' => $u->idNumber()],
            'acpm_membership' => $u->hasMany(GlueUpMember::class)->get()->map(fn ($m) => collect($m->attributesToArray())->except(['id', 'user_id', 'company_id', 'synced_at', 'ask_queued', 'renewal_notice', 'notes'])->filter()),
            'enrolments' => $u->enrolments->map(fn ($e) => ['course' => $e->course?->title, 'enrolled_at' => $e->enrolled_at, 'completed_at' => $e->completed_at, 'progress' => $e->progress_percent]),
            'certificates' => $u->certificates->map->only(['number', 'course_title', 'cpd_credits', 'issued_at', 'revoked_at']),
            'cpd' => $u->cpdEntries->map->only(['description', 'credits', 'cycle_year', 'source', 'awarded_at']),
            'orders' => $u->orders->map(fn ($o) => ['number' => $o->number, 'status' => $o->status, 'total' => $o->total_cents / 100, 'date' => $o->created_at, 'items' => $o->items->pluck('name')]),
            'quiz_attempts' => $u->quizAttempts->map(fn ($a) => ['quiz' => $a->quiz?->title, 'percent' => $a->percent, 'passed' => $a->passed, 'submitted_at' => $a->submitted_at]),
            'notes' => $u->notes->map->only(['body', 'updated_at']),
            'companies' => $u->companyMemberships()->with('company')->get()->map(fn ($m) => ['company' => $m->company->name, 'status' => $m->status, 'since' => $m->created_at]),
            'access' => $u->accessGrants()->with('company')->get()->map(fn ($g) => ['from' => $g->company?->name ?? 'ACPM', 'for' => $g->summary, 'given' => $g->created_at]),
            'reviews' => $u->reviews->map->only(['rating', 'title', 'body', 'created_at']),
        ];

        return response()->streamDownload(fn () => print(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 'acpm-my-data.json', ['Content-Type' => 'application/json']);
    }

    /** POPIA: right to deletion. Certificates stay verifiable but are anonymised. */
    public function destroy(Request $request)
    {
        $request->validate(['password' => 'required|current_password', 'confirm' => 'required|in:DELETE']);
        $user = $request->user();
        Auth::logout();
        $user->delete(); // certificates are kept (user_id set null) so they remain verifiable
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account and personal data have been deleted.');
    }
}
