<?php

namespace App\Services;

use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Support\AlertHooks;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/** POPIA section 69: marketing needs consent, people may be asked for it once, and can always stop it. */
class MarketingConsent
{
    /** Records a yes or no everywhere the address occurs. */
    public function set(string $email, bool $agreed, string $source): void
    {
        $email = strtolower(trim($email));
        $before = $this->allowed($email);
        User::where('email', $email)->update(['marketing_opt_in' => $agreed]);
        $values = ['consent' => $agreed ? 'yes' : 'no', 'consent_at' => now(), 'consent_source' => $source];
        $member = GlueUpMember::where('email', $email)->update($values);
        $lead = Lead::where('email', $email)->first();
        if ($lead) {
            $lead->update($values);
        } elseif (! $agreed && ! $member) {
            Lead::create(['email' => $email, 'source' => 'Opt-out'] + $values); // remembered, so a later import cannot add them again
        }
        if ($before !== $agreed) {
            AlertHooks::raise($agreed ? 'consent_yes' : 'consent_no', $email.($agreed ? ' agreed to marketing' : ' opted out of marketing'), ['Where: '.$source], url('/admin/leads'));
        }
    }

    public function allowed(string $email): bool
    {
        $email = strtolower($email);
        $known = Lead::where('email', $email)->pluck('consent')->merge(GlueUpMember::where('email', $email)->pluck('consent'));

        return ! $known->contains('no') && ($known->contains('yes') || User::where('email', $email)->where('marketing_opt_in', true)->exists());
    }

    /** Asks for consent once. Returns false if this person was already asked or has answered. */
    public function ask(Lead|GlueUpMember $lead): bool
    {
        if ($lead->consent !== 'unknown' || $lead->consent_requested_at) {
            return false;
        }
        $lead->update(['consent_requested_at' => now(), 'ask_queued' => false]);
        Notification::route('mail', $lead->email)->notify(new LmsNotification('consent_request', [
            'subject' => 'May we tell you about ACPM training?',
            'heading' => 'Would you like to hear about our training?',
            'lines' => [
                'You are on the contact list of the Association of Construction Project Managers (ACPM). We would like to email you now and then about CPD programmes and events on the ACPM Training Hub.',
                'We need your permission first. If you agree, please use the button. If you do nothing, we will not send you marketing emails and will not ask again.',
            ],
            'action' => ['Yes, keep me informed', self::url($lead->email, 'yes')],
        ]));

        return true;
    }

    public static function url(string $email, string $choice): string
    {
        return URL::signedRoute('email-preferences', ['email' => strtolower($email), 'choice' => $choice]);
    }
}
