<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;

/**
 * Finds the records ACPM already has for an email address (accounts, Glue Up members, company staff, leads)
 * and lets the owner of that address take them over.
 * POPIA: what we hold is only ever shown behind a link sent to the address itself, never on the sign-up page.
 */
class KnownPerson
{
    public function exists(string $email): bool
    {
        $email = strtolower(trim($email));

        return User::where('email', $email)->exists()
            || GlueUpMember::where('email', $email)->exists()
            || CompanyMember::where('email', $email)->exists()
            || Company::where('contact_email', $email)->exists()
            || Lead::where('email', $email)->exists();
    }

    /** What the claim page shows once the person has opened the link. */
    public function details(string $email): array
    {
        $user = User::where('email', $email)->first();
        $member = GlueUpMember::where('email', $email)->orderByDesc('is_active')->latest('member_since')->first();
        $staff = CompanyMember::with('company')->where('email', $email)->whereIn('status', ['listed', 'invited', 'requested', 'active'])->get();
        $contact = Company::where('contact_email', $email)->where(fn ($q) => $q->whereNull('contact_user_id')->when($user, fn ($q) => $q->orWhere('contact_user_id', $user->id)))->get();
        $people = collect([$user, $member, $staff->first(), Lead::where('email', $email)->first()])->filter();
        [$first, $last] = array_pad(explode(' ', (string) $contact->first()?->contact_name, 2), 2, null);

        return [
            'email' => $email,
            'user' => $user,
            'first_name' => $people->pluck('first_name')->filter()->first() ?: $first,
            'last_name' => $people->pluck('last_name')->filter()->first() ?: $last,
            'membership' => $member ? ['type' => $member->membership_type, 'active' => $member->is_active] : null,
            // Only companies that somebody manages here can see anything; the others are just a name from a contact list
            'accepts' => $staff->filter(fn ($m) => $m->status === 'invited' || ($m->status === 'listed' && $m->source !== 'import'))->pluck('company.name'),
            'staff' => $staff,
            'contact' => $contact,
        ];
    }

    public function sendClaimLink(string $email): void
    {
        $email = strtolower(trim($email));
        // Sent at once: the person is waiting for it. Nothing in it says what is on record.
        Notification::route('mail', $email)->notifyNow(new LmsNotification('account_link', [
            'subject' => 'Your ACPM Training Hub account',
            'heading' => 'We already have your details',
            'lines' => [
                'Someone, hopefully you, used this email address to sign up on the ACPM Training Hub. We already have a record for it, so there is no need to start again.',
                'Use the button to check your details, choose a password and log in. The link works for 60 minutes.',
                'If this was not you, please ignore this email. Nothing will change.',
            ],
            'action' => ['Check my details', $this->claimUrl($email)],
        ]));
    }

    /** The link stops working once it has been used, because the password it was made for has changed. */
    public function claimUrl(string $email, int $minutes = 60): string
    {
        $token = Crypt::encryptString(json_encode(['e' => strtolower($email), 'x' => now()->addMinutes($minutes)->timestamp, 'p' => $this->fingerprint($email)]));

        return route('register.claim', ['token' => strtr(rtrim($token, '='), '+/', '-_')]);
    }

    /** The address a link was sent to, or null when it is invalid, used or too old. */
    public function emailFrom(string $token): ?string
    {
        $data = rescue(fn () => json_decode(Crypt::decryptString(strtr($token, '-_', '+/')), true), null, false);

        return is_array($data) && isset($data['e'], $data['x'], $data['p']) && $data['x'] > now()->timestamp && hash_equals($this->fingerprint($data['e']), $data['p']) ? $data['e'] : null;
    }

    private function fingerprint(string $email): string
    {
        return hash_hmac('sha256', strtolower($email).'|'.(User::where('email', strtolower($email))->first()?->getAuthPassword() ?? 'new'), (string) config('app.key'));
    }
}
