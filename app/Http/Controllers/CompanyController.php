<?php

namespace App\Http\Controllers;

use App\Models\AccessGrant;
use App\Models\AccessGrantUse;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Course;
use App\Models\Product;
use App\Models\TokenBatch;
use App\Services\AccessService;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Corporate accounts on the website: the main contact's dashboard, staff approvals and tokens. */
class CompanyController extends Controller
{
    public function __construct(private CompanyService $companies, private AccessService $access) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $managed = Company::managedBy($user)->orderBy('name')->get();
        $company = $managed->firstWhere('id', (int) $request->query('company')) ?? $managed->first();
        if (! $company) {
            return view('company.start', ['memberships' => $user->companyMemberships()->with('company')->whereIn('status', ['requested', 'invited', 'active', 'declined'])->get()]);
        }

        // Requests from addresses that were never confirmed are not shown: they may not be who they say they are
        $members = $company->members()->with('user')->whereNotIn('status', ['declined', 'removed'])->get()
            ->reject(fn (CompanyMember $m) => $m->status === 'requested' && ! $m->user?->hasVerifiedEmail())
            ->sortBy(fn (CompanyMember $m) => strtolower($m->display_name))->values();
        $batches = $company->batches()->latest()->get();
        $usable = $batches->filter(fn (TokenBatch $b) => $b->available() > 0)->values();

        return view('company.show', [
            'company' => $company,
            'managed' => $managed,
            'ready' => $company->status === 'active' && $user->hasVerifiedEmail(),
            'isContact' => $company->contact_user_id === $user->id,
            'requests' => $members->where('status', 'requested')->values(),
            'members' => $members->where('status', '!=', 'requested')->values(),
            'tokens' => $company->tokenSummary(),
            'batches' => $batches,
            'usable' => $usable,
            'courses' => $usable->flatMap(fn (TokenBatch $b) => $b->coveredCourses()->get(['id', 'title']))->unique('id')->sortBy('title')->values(),
            'grants' => $company->grants()->with(['user', 'uses.course', 'uses.enrolment'])->withCount('uses')->latest()->get()
                ->reject(fn (AccessGrant $g) => $g->revoked_at && $g->uses->isEmpty())->groupBy('user_id'),
            'products' => Product::where('type', 'tokens')->where('is_active', true)->orderBy('price_cents')->get(),
        ]);
    }

    /** An existing learner opens a corporate account. */
    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|min:2|max:190', 'registration_no' => 'nullable|string|max:60', 'vat_number' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:60', 'address' => 'nullable|string|max:500', 'company_choice' => 'nullable|string|max:20', 'authorised' => 'accepted',
        ], ['authorised.accepted' => 'Please confirm that you may open an account for this company.']);
        abort_if(Company::where('contact_user_id', $user->id)->count() >= 5, 422, 'Please contact ACPM to open more corporate accounts.');

        $similar = Company::similarTo($data['name']);
        if (($data['company_choice'] ?? null) !== 'new' && $similar->isNotEmpty()) {
            $chosen = $similar->firstWhere('id', (int) ($data['company_choice'] ?? 0));

            return $chosen ? $this->join($request->merge(['company_id' => $chosen->id]))
                : back()->withInput()->with('similar', $similar->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all());
        }
        $this->companies->open($user, collect($data)->except('company_choice', 'authorised')->all());

        return redirect()->route('company.index')->with('success', 'Your corporate account has been created.');
    }

    public function join(Request $request)
    {
        $data = $request->validate(['company_id' => 'required|integer'], ['company_id.required' => 'Please choose your company from the list.']);
        $company = Company::where('is_listed', true)->where('status', 'active')->findOrFail($data['company_id']);
        $member = $this->companies->requestToJoin($request->user(), $company);

        return redirect()->route('company.index')->with('success', match (true) {
            $member->status === 'active' => 'You are linked to '.$company->name.'.',
            ! $request->user()->hasVerifiedEmail() => 'Please verify your email address. We will then ask '.$company->name.' to confirm that you work there.',
            default => 'We have asked '.$company->name.' to confirm that you work there. You will get an email when they decide.',
        });
    }

    /** The person accepts or declines an invitation, or leaves. */
    public function respond(Request $request, CompanyMember $member)
    {
        $user = $request->user();
        abort_unless($member->user_id === $user->id && $member->company->contact_user_id !== $user->id, 404);
        if ($request->validate(['answer' => 'required|in:accept,leave'])['answer'] === 'leave') {
            $this->companies->remove($member);

            return back()->with('success', 'You are not linked to '.$member->company->name.' any more.');
        }
        abort_unless($member->status === 'invited', 404);
        if (! $user->hasVerifiedEmail()) {
            return back()->with('warning', 'Please verify your email address first, then accept the invitation.');
        }
        $member->update(['status' => 'active', 'decided_at' => now(), 'decided_by' => 'Invitation accepted']);
        $this->companies->linkUser($user);

        return back()->with('success', 'You are now linked to '.$member->company->name.'.');
    }

    public function addStaff(Request $request, Company $company)
    {
        $this->manage($request, $company);
        $data = $request->validate(['emails' => 'required|string|max:20000']);

        $done = 0;
        $bad = [];
        foreach (array_slice(array_filter(array_map('trim', preg_split('/[\r\n;]+/', $data['emails']))), 0, 200) as $line) {
            // "thandi@company.co.za, Thandi, Mokoena", or several plain addresses on one line
            $people = substr_count($line, '@') > 1
                ? array_map(fn ($p) => [$p], preg_split('/[\s,]+/', $line, -1, PREG_SPLIT_NO_EMPTY))
                : [array_map('trim', explode(',', $line))];
            foreach ($people as $p) {
                if (! filter_var($p[0], FILTER_VALIDATE_EMAIL)) {
                    $bad[] = $p[0];

                    continue;
                }
                $this->companies->invite($company, $p[0], $request->user(), isset($p[1]) ? Str::limit($p[1], 80, '') : null, isset($p[2]) ? Str::limit($p[2], 80, '') : null);
                $done++;
            }
        }

        return back()->with($bad ? 'warning' : 'success', $done.' '.Str::plural('person', $done).' added. New people get an email to accept.'.($bad ? ' Not recognised as email addresses: '.Str::limit(implode(', ', $bad), 200) : ''));
    }

    public function updateStaff(Request $request, Company $company, CompanyMember $member)
    {
        $this->manage($request, $company);
        abort_unless($member->company_id === $company->id, 404);
        $action = $request->validate(['action' => 'required|in:approve,decline,invite,remove,manager'])['action'];
        $name = $member->display_name;

        switch ($action) {
            case 'approve':
            case 'decline':
                $this->companies->decide($member, $action === 'approve', $request->user()->name);
                $message = $action === 'approve' ? $name.' is now part of your account.' : 'The request from '.$name.' was declined.';
                break;
            case 'invite':
                if ($member->status === 'invited' && $member->notified_at?->gt(now()->subHour())) {
                    return back()->with('info', $name.' was invited less than an hour ago.');
                }
                $this->companies->invite($company, $member->email, $request->user());
                $message = 'We have emailed an invitation to '.$name.'.';
                break;
            case 'manager':
                abort_unless($company->contact_user_id === $request->user()->id && $member->status === 'active' && $member->user_id !== $request->user()->id, 403);
                $member->update(['can_manage' => ! $member->can_manage]);
                $message = $member->can_manage ? $name.' can now manage staff and tokens as well.' : $name.' can no longer manage this account.';
                break;
            default:
                abort_if($member->user_id && $member->user_id === $company->contact_user_id, 422, 'The main contact cannot be removed.');
                $this->companies->remove($member);
                $message = $name.' was removed. Unused tokens are back in your account.';
        }

        return back()->with('success', $message);
    }

    public function assign(Request $request, Company $company)
    {
        $this->manage($request, $company);
        $data = $request->validate([
            'members' => 'required|array|min:1|max:500', 'members.*' => 'integer',
            'mode' => 'required|in:course,any,list',
            'course_id' => 'required_if:mode,course|nullable|integer',
            'batch_id' => 'required_unless:mode,course|nullable|integer',
            'quantity' => 'required_unless:mode,course|nullable|integer|min:1|max:100',
            'course_ids' => 'required_if:mode,list|nullable|array', 'course_ids.*' => 'integer',
        ], [
            'members.required' => 'Please tick at least one person.',
            'course_id.required_if' => 'Please choose a programme.',
            'course_ids.required_if' => 'Please tick the programmes they may choose from.',
            'batch_id.required_unless' => 'Please choose which tokens to use.',
        ]);

        $members = $company->members()->with('user')->whereKey($data['members'])->get();
        $result = $data['mode'] === 'course'
            ? $this->companies->assignCourse($company, $members, Course::findOrFail($data['course_id']), $request->user())
            : $this->companies->assignChoice($company, $members, $company->batches()->findOrFail($data['batch_id']), (int) $data['quantity'], $data['mode'] === 'list' ? $data['course_ids'] : null, $request->user());

        $done = count($result['done']);

        return back()->with($result['skipped'] ? 'warning' : 'success', trim(($done ? 'Tokens given to '.$done.' '.Str::plural('person', $done).'. ' : '')
            .($result['skipped'] ? implode('. ', array_slice($result['skipped'], 0, 5)).'.' : '')));
    }

    public function takeBack(Request $request, Company $company, AccessGrant $grant)
    {
        $this->manage($request, $company);
        abort_unless($grant->company_id === $company->id && ! $grant->revoked_at, 404);
        $this->access->revoke($grant);

        return back()->with('success', 'Unused tokens are back in your account. Programmes already started stay open.');
    }

    /** Asks ACPM for a quotation for tokens. */
    public function quote(Request $request, Company $company)
    {
        $this->manage($request, $company);
        $data = $request->validate(['tokens' => 'required|integer|min:1|max:10000', 'message' => 'nullable|string|max:1000']);
        app(StaffAlerts::class)->raise('company_quote', 'Token request from '.$company->name, [
            $request->user()->name.' ('.$request->user()->email.') would like '.$data['tokens'].' tokens for '.$company->name.'.',
            ($data['message'] ?? null) ? 'Message: '.$data['message'] : null,
        ], $this->companies->adminUrl($company), ['reply_to' => $request->user()->email]);

        return back()->with('success', 'Thank you. ACPM will contact you about '.$data['tokens'].' tokens.');
    }

    public function export(Request $request, Company $company)
    {
        $this->manage($request, $company);
        $uses = AccessGrantUse::whereHas('grant', fn ($q) => $q->where('company_id', $company->id))->with(['grant.user', 'course', 'enrolment'])->get();

        return response()->streamDownload(function () use ($uses) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Email', 'Programme', 'CPD credits', 'Token used', 'Progress %', 'Status', 'Completed', 'Certificate']);
            foreach ($uses as $use) {
                $user = $use->grant->user;
                $row = [$user->name, $user->email, $use->course->title, $use->course->cpd_credits, $use->created_at->format('Y-m-d'), $use->enrolment->progress_percent ?? 0,
                    $use->enrolment->status_label, $use->enrolment->completed_at?->format('Y-m-d'), $user->certificates()->where('course_id', $use->course_id)->whereNull('revoked_at')->value('number')];
                // A name must not become a formula when the file is opened in Excel
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, Str::slug($company->name).'-training.csv', ['Content-Type' => 'text/csv']);
    }

    // The link in the approval email works without logging in, and only the buttons on the page change anything

    public function showRequest(CompanyMember $member)
    {
        return view('company.request', ['member' => $member->load('company')]);
    }

    public function decideRequest(Request $request, CompanyMember $member)
    {
        $this->companies->decide($member, $request->validate(['answer' => 'required|in:approve,decline'])['answer'] === 'approve', 'Email link');

        return redirect()->to($request->fullUrl());
    }

    private function manage(Request $request, Company $company): void
    {
        abort_unless(Company::managedBy($request->user())->whereKey($company->id)->exists(), 404);
        abort_unless($company->status === 'active', 403, 'This corporate account is not active yet. Please contact ACPM.');
        abort_unless($request->user()->hasVerifiedEmail(), 403, 'Please verify your email address first.');
    }
}
