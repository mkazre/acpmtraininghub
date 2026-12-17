<?php

namespace App\Services;

use App\Models\AccessGrant;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Course;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\TokenBatch;
use App\Models\User;
use App\Notifications\LmsNotification;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Corporate accounts: who belongs to which company, approvals, and handing out tokens. */
class CompanyService
{
    public function __construct(private AccessService $access) {}

    /** Opens a corporate account. It waits for ACPM when a company with the same name already exists. */
    public function open(User $contact, array $details, string $source = 'signup', bool $checkName = true): Company
    {
        $taken = $checkName && Company::accounts()->where('search_name', Company::normalise($details['name']))->exists();
        $company = Company::create(array_filter($details) + [
            'status' => $taken ? 'pending' : 'active',
            'contact_user_id' => $contact->id,
            'contact_name' => $contact->name,
            'contact_email' => $contact->email,
            'source' => $source,
        ]);
        $this->addContact($company, $contact);

        return $company;
    }

    /** The main contact is on the staff list too, so they can use tokens themselves. */
    public function addContact(Company $company, User $contact): void
    {
        CompanyMember::updateOrCreate(['company_id' => $company->id, 'email' => strtolower($contact->email)], [
            'user_id' => $contact->id, 'first_name' => $contact->first_name, 'last_name' => $contact->last_name,
            'status' => 'active', 'decided_at' => now(),
        ]);
    }

    /** A person says they work for this company. The main contact decides, unless the company already listed or invited them. */
    public function requestToJoin(User $user, Company $company): CompanyMember
    {
        $member = CompanyMember::firstOrNew(['company_id' => $company->id, 'email' => strtolower($user->email)]);
        if ($member->status === 'active') {
            return $member;
        }
        $known = $member->exists && in_array($member->status, ['listed', 'invited']);
        $member->fill(['user_id' => $user->id, 'first_name' => $user->first_name, 'last_name' => $user->last_name]);
        if (! $known) {
            $member->fill(['status' => 'requested', 'can_manage' => false, 'decided_at' => null, 'decided_by' => null]);
        }
        $member->save();
        $known ? $this->linkUser($user, true) : ($user->hasVerifiedEmail() && $this->askForApproval($member));

        return $member->refresh();
    }

    /** Emails the main contact. Runs only once the person has confirmed their own address. */
    public function askForApproval(CompanyMember $member): void
    {
        if ($member->status !== 'requested' || $member->notified_at?->gt(now()->subDay())) {
            return;
        }
        $company = $member->company;
        $member->update(['notified_at' => now()]);
        $emails = $company->managerEmails()->reject(fn ($e) => $e === $member->email);
        if ($emails->isEmpty()) {
            app(StaffAlerts::class)->raise('company_undecided', $member->display_name.' asks to join '.$company->name, [
                'This company has no main contact yet, so ACPM needs to decide: '.$member->display_name.' ('.$member->email.').',
            ], $this->adminUrl($company));

            return;
        }
        foreach ($emails as $email) {
            $this->mail($email, [
                'subject' => 'Please confirm: does '.$member->display_name.' work for '.$company->name.'?',
                'heading' => 'Someone wants to join your corporate account',
                'lines' => [
                    $member->display_name.' ('.$member->email.') signed up on the ACPM Training Hub as part of '.$company->name.'.',
                    'Please confirm whether this person belongs to your company. They cannot use your tokens until you approve them.',
                    'The link works for 14 days.',
                ],
                'action' => ['Approve or decline', URL::temporarySignedRoute('company.requests.show', now()->addDays(14), $member)],
            ]);
        }
    }

    public function decide(CompanyMember $member, bool $approve, string $by): void
    {
        if ($member->status !== 'requested' || ($approve && ! $member->user?->hasVerifiedEmail())) {
            return;
        }
        $member->update(['status' => $approve ? 'active' : 'declined', 'decided_at' => now(), 'decided_by' => $by]);
        $company = $member->company->name;
        $member->user?->notify(new LmsNotification('company_update', $approve ? [
            'subject' => 'You are now linked to '.$company,
            'heading' => 'Your company approved you',
            'lines' => [$company.' confirmed that you are part of their corporate account.', 'You will get an email when they give you tokens for training.'],
            'action' => ['Go to My learning', route('my-learning')],
        ] : [
            'subject' => 'Your request to join '.$company,
            'heading' => 'Your request was not approved',
            'lines' => [$company.' did not confirm your request to join their corporate account.', 'You can still use your own account as usual. If this is a mistake, please speak to your company.'],
        ]));
    }

    /** The company adds someone. They are only linked after accepting. */
    public function invite(Company $company, string $email, User $by, ?string $first = null, ?string $last = null): CompanyMember
    {
        $email = strtolower(trim($email));
        $member = CompanyMember::firstOrNew(['company_id' => $company->id, 'email' => $email]);
        if ($member->status === 'active') {
            return $member;
        }
        if ($member->status === 'requested' && $member->user?->hasVerifiedEmail()) {
            $this->decide($member, true, $by->name);

            return $member;
        }
        $user = User::firstOrCreate(['email' => $email], [
            'first_name' => $first ?: ($member->first_name ?: Str::before($email, '@')), 'last_name' => $last ?: $member->last_name,
            'password' => Hash::make(Str::random(40)),
        ]);
        if ($user->wasRecentlyCreated) {
            $user->assignRole('learner');
        }
        $member->fill([
            'user_id' => $user->id, 'status' => 'invited', 'source' => $member->source ?? 'invite', 'notified_at' => now(),
            'first_name' => $first ?: $member->first_name, 'last_name' => $last ?: $member->last_name,
        ])->save();
        $this->mail($email, [
            'subject' => $company->name.' invites you to the ACPM Training Hub',
            'heading' => 'Your company has added you to its training account',
            'lines' => [
                $by->name.' added you to the corporate account of '.$company->name.' on the ACPM Training Hub, where your company can pay for your training and CPD.',
                'Use the button to check your details and choose a password. The link works for 14 days. If you already have an account, you can also log in as usual and accept there.',
                'By accepting, you agree that '.$company->name.' can see your progress and certificates for the training it pays for. If you do not know this company, please ignore this email.',
            ],
            'action' => ['Accept the invitation', app(KnownPerson::class)->claimUrl($email, 14 * 24 * 60)],
        ]);

        return $member;
    }

    /**
     * Connects an account to its company records. Does nothing until the email address is proven,
     * because the address decides who becomes a company's main contact.
     */
    public function linkUser(User $user, bool $acceptInvitations = false): void
    {
        if (! $user->hasVerifiedEmail()) {
            return;
        }
        $email = strtolower($user->email);
        foreach (Company::whereNull('contact_user_id')->where('contact_email', $email)->get() as $company) {
            $company->update(['contact_user_id' => $user->id, 'contact_name' => $user->name]);
            $this->addContact($company, $user);
        }
        foreach (CompanyMember::where('email', $email)->whereIn('status', ['listed', 'invited', 'requested', 'active'])->get() as $member) {
            // From a contact export: the person typed this company name once. Where somebody manages the account, they decide.
            if ($member->status === 'listed' && $member->source === 'import' && $member->company->managerEmails()->reject(fn ($e) => $e === $email)->isNotEmpty()) {
                $member->update(['user_id' => $user->id, 'status' => 'requested']);
                $this->askForApproval($member);

                continue;
            }
            $accept = $member->status === 'listed' || ($acceptInvitations && $member->status === 'invited');
            $member->update(['user_id' => $user->id] + ($accept ? ['status' => 'active', 'decided_at' => now(), 'decided_by' => $member->status === 'listed' ? 'Glue Up' : 'Invitation accepted'] : []));
            $this->askForApproval($member);
        }

        // Programmes a company already picked for this person open now that we know who they are
        foreach (AccessGrant::usable()->where('user_id', $user->id)->whereNotNull('company_id')->where('scope', 'courses')->where('quantity', 1)->doesntHave('uses')->get() as $grant) {
            if (count($grant->course_ids ?? []) === 1 && $course = Course::find($grant->course_ids[0])) {
                try {
                    $this->access->start($user, $course, $grant);
                } catch (DomainException) {
                    // stays available under My learning
                }
            }
        }
    }

    /** Ends the link. Tokens not yet used go back to the company; started programmes stay with the person. */
    public function remove(CompanyMember $member): void
    {
        if ($member->user_id) {
            AccessGrant::where('company_id', $member->company_id)->where('user_id', $member->user_id)->whereNull('revoked_at')->get()
                ->each(fn (AccessGrant $g) => $this->access->revoke($g));
        }
        $member->update(['status' => 'removed', 'can_manage' => false, 'decided_at' => now()]);
    }

    /** One token per person for one programme, which opens for them straight away. @return array{done: array, skipped: array} */
    public function assignCourse(Company $company, Collection $members, Course $course, User $by): array
    {
        return $this->assign($members, function (CompanyMember $member) use ($company, $course, $by) {
            if ($member->user->enrolments()->where('course_id', $course->id)->get()->contains(fn ($e) => $e->isActive())) {
                throw new DomainException('already has this programme');
            }
            $waiting = AccessGrant::usable()->where('company_id', $company->id)->where('user_id', $member->user_id)->where('scope', 'courses')->withCount('uses')->get();
            if ($waiting->contains(fn (AccessGrant $g) => $g->course_ids === [$course->id] && $g->remaining() > 0)) {
                throw new DomainException('already has a token for this programme');
            }
            $grant = $this->grant($company, $member, 1, $by, $course);
            try {
                $this->access->start($member->user, $course, $grant);
            } catch (DomainException) {
                // They still have to accept, or must finish an earlier programme first
                $this->access->announce($grant, $company->name);
            }
        });
    }

    /** A number of tokens per person, for programmes they choose themselves. @param int[]|null $courseIds only from this list */
    public function assignChoice(Company $company, Collection $members, TokenBatch $batch, int $each, ?array $courseIds, User $by): array
    {
        return $this->assign($members, function (CompanyMember $member) use ($company, $batch, $each, $courseIds, $by) {
            $this->access->announce($this->grant($company, $member, $each, $by, null, $batch, $courseIds), $company->name);
        });
    }

    private function assign(Collection $members, callable $each): array
    {
        $result = ['done' => [], 'skipped' => []];
        foreach ($members as $member) {
            if (! $member->user || ! in_array($member->status, ['active', 'invited'])) {
                $result['skipped'][] = $member->display_name.' has not been invited yet';

                continue;
            }
            try {
                DB::transaction(fn () => $each($member));
                $result['done'][] = $member->display_name;
            } catch (DomainException $e) {
                $result['skipped'][] = $member->display_name.' '.$e->getMessage();
            }
        }

        return $result;
    }

    private function grant(Company $company, CompanyMember $member, int $quantity, User $by, ?Course $course = null, ?TokenBatch $batch = null, ?array $courseIds = null): AccessGrant
    {
        // Locking the batches stops two people from handing out the same token
        $batch = TokenBatch::where('company_id', $company->id)->when($batch, fn ($q) => $q->whereKey($batch->id))->lockForUpdate()->get()
            ->filter(fn (TokenBatch $b) => $b->available() >= $quantity && (! $course || $b->covers($course)))
            ->sortBy(fn (TokenBatch $b) => [$b->scope === 'all' ? 1 : 0, $b->expires_at?->timestamp ?? PHP_INT_MAX])
            ->first() ?? throw new DomainException('was skipped: there are not enough tokens left');
        if ($courseIds !== null) {
            $courseIds = $batch->coveredCourses()->whereIn('id', $courseIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (count($courseIds) < $quantity) {
                throw new DomainException('was skipped: choose at least '.$quantity.' programmes for the list');
            }
        }

        return AccessGrant::create([
            'user_id' => $member->user_id, 'company_id' => $company->id, 'token_batch_id' => $batch->id, 'quantity' => $quantity,
            'scope' => $course || $courseIds ? 'courses' : $batch->scope,
            'course_ids' => $course ? [$course->id] : ($courseIds ?: $batch->course_ids),
            'category_ids' => $course || $courseIds ? null : $batch->category_ids,
            'include_closed' => $batch->include_closed,
            'use_by' => $batch->expires_at,
            'granted_by' => $by->id,
        ]);
    }

    /** Moves everything from a duplicate company into this one and deletes the duplicate. */
    public function merge(Company $from, Company $into): void
    {
        DB::transaction(function () use ($from, $into) {
            foreach ($from->members as $member) {
                $same = $into->members()->where('email', $member->email)->first();
                if (! $same) {
                    $member->update(['company_id' => $into->id]);
                } elseif ($member->status === 'active') {
                    $same->update(['status' => 'active', 'user_id' => $member->user_id ?? $same->user_id]);
                }
            }
            $from->batches()->update(['company_id' => $into->id]);
            $from->grants()->update(['company_id' => $into->id]);
            $details = $from->only(['glueup_id', 'glueup_membership_id', 'membership_type', 'membership_status', 'member_since', 'phone', 'registration_no', 'vat_number', 'address', 'contact_user_id', 'contact_name', 'contact_email',
                'glueup_company_id', 'email', 'website', 'contact_phone', 'city', 'province', 'country', 'postal_code', 'member_no', 'membership_expires_at', 'membership_left_at', 'seal_url', 'certificate_url', 'certificate_image_url', 'glueup_created_at']);
            $aliases = array_values(array_unique(array_filter([...(array) $into->glueup_aliases, ...(array) $from->glueup_aliases, $into->glueup_company_id ? $from->glueup_company_id : null])));
            GlueUpMember::where('company_id', $from->id)->update(['company_id' => $into->id]);
            Lead::where('company_id', $from->id)->update(['company_id' => $into->id]);
            $from->delete();
            foreach ($details as $key => $value) {
                $into->{$key} ??= $value;
            }
            $into->glueup_aliases = $aliases ?: null;
            $into->save();
        });
    }

    public function adminUrl(Company $company): string
    {
        return url('/admin/corporate-accounts/'.$company->id.'/edit');
    }

    private function mail(string $email, array $data): void
    {
        Notification::route('mail', $email)->notify(new LmsNotification('company_request', $data));
    }
}
