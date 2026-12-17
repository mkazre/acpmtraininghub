<?php

namespace App\Support;

/**
 * Everything ACPM staff can be emailed about, with the setting used until somebody changes it in
 * System, Notifications. Raised by App\Support\AlertHooks and a few services.
 */
class AlertEvents
{
    public const MODES = ['off' => 'Off', 'now' => 'Straight away', 'daily' => 'Daily summary'];

    /** group => [label, [event => [label, default mode, explanation]]] */
    public const GROUPS = [
        'people' => ['Sign-ups and accounts', [
            'user_signup' => ['New sign-up', 'now', 'Someone created their own account: sign-up page, checkout or Glue Up login.'],
            'user_added' => ['Account added for someone', 'daily', 'Added by staff, a company, a team leader, an import or the API.'],
            'user_verified' => ['Email address confirmed', 'off', null],
            'user_email' => ['Email address changed', 'daily', null],
            'user_password' => ['Password changed or reset', 'off', 'The password itself is never shown.'],
            'user_deleted' => ['Account deleted', 'now', 'By the person themselves or by staff.'],
            'member_new' => ['New ACPM members found in Glue Up', 'daily', null],
            'lead_converted' => ['Lead became an ACPM member', 'now', 'By staff or because they joined in Glue Up.'],
            'member_due' => ['Memberships due for renewal', 'now', 'Their last day has passed and the grace period is running.'],
            'member_lapsed' => ['Memberships lapsed', 'now', 'The grace period is over and member prices have stopped.'],
        ]],
        'corporate' => ['Corporate accounts and tokens', [
            'company_new' => ['New corporate account', 'now', 'Also says when the name already exists and ACPM needs to check it.'],
            'company_undecided' => ['Staff request that ACPM must decide', 'now', 'The company has no main contact yet.'],
            'company_quote' => ['Request for tokens or a quotation', 'now', null],
            'company_join' => ['Someone asks to join a company', 'daily', 'The main contact of the company decides.'],
            'company_decided' => ['Join request approved or declined', 'daily', null],
            'company_invited' => ['Company invited a staff member', 'daily', null],
            'company_removed' => ['Staff member removed from a company', 'daily', null],
            'company_contact' => ['Main contact linked or changed', 'now', null],
            'tokens_added' => ['Tokens bought or added', 'now', null],
            'tokens_given' => ['Tokens given to staff members', 'daily', null],
            'tokens_used' => ['Token used to start a programme', 'daily', null],
            'tokens_out' => ['Company has no tokens left', 'now', 'A good moment to offer more.'],
            'tokens_expiring' => ['Tokens expire within 30 days', 'now', 'Only when some are still unused.'],
        ]],
        'sales' => ['Orders and payments', [
            'order_paid' => ['Payment received', 'now', null],
            'order_eft' => ['EFT order waiting for payment', 'now', 'Mark it as paid once the money is in the bank.'],
            'order_started' => ['Online payment started', 'off', 'The buyer went to the payment page but has not paid yet.'],
            'order_failed' => ['Payment failed', 'now', null],
            'order_refunded' => ['Refund recorded', 'now', null],
            'gift_claimed' => ['Gift claimed', 'daily', null],
            'cart_abandoned' => ['Cart left without paying', 'daily', null],
            'coupon_limit' => ['Discount code fully used', 'now', null],
            'coupon_changed' => ['Discount code added or changed', 'daily', null],
            'price_changed' => ['Price added or changed', 'daily', null],
            'payment_error' => ['Payment provider not working', 'now', 'A buyer could not reach the payment page.'],
        ]],
        'learning' => ['Learning', [
            'enrol_self' => ['Learner enrolled themselves', 'now', 'Free and open programmes.'],
            'enrol_other' => ['Learner enrolled another way', 'daily', 'Bought, given by ACPM, a token, a team or the API.'],
            'course_completed' => ['Programme completed', 'daily', null],
            'certificate_issued' => ['Certificate issued', 'daily', null],
            'certificate_failed' => ['Certificate could not be made', 'now', null],
            'certificate_revoked' => ['Certificate withdrawn', 'now', null],
            'quiz_marking' => ['Quiz needs marking', 'now', 'Written answers wait for a facilitator.'],
            'quiz_passed' => ['Quiz passed', 'off', null],
            'quiz_failed' => ['Quiz not passed', 'daily', null],
            'quiz_blocked' => ['Learner has no quiz attempts left', 'now', null],
            'assignment_new' => ['Assignment handed in', 'now', null],
            'assignment_reviewed' => ['Assignment reviewed', 'off', null],
            'discussion' => ['Question or reply in a lesson', 'now', 'Also says when it waits for approval.'],
            'review' => ['Programme review', 'daily', 'Also says when it waits for approval.'],
            'access_given' => ['Access given to a learner', 'daily', null],
            'access_taken' => ['Access taken back', 'daily', null],
            'access_expiring' => ['Learner access ends within 7 days', 'daily', null],
            'team_added' => ['Team leader added learners', 'daily', null],
            'badge' => ['Badge earned', 'off', null],
        ]],
        'marketing' => ['Forms and marketing', [
            'form' => ['Website form sent in', 'now', 'Contact forms and all other forms.'],
            'lead_new' => ['Lead added', 'daily', null],
            'lead_import' => ['Leads or Glue Up records imported', 'daily', null],
            'consent_yes' => ['Someone agreed to marketing', 'daily', null],
            'consent_no' => ['Someone opted out of marketing', 'daily', null],
            'campaign_done' => ['Marketing email finished sending', 'now', 'With the number sent and not sent.'],
        ]],
        'security' => ['Security', [
            'login_failed' => ['Repeated failed logins', 'now', 'Five or more wrong passwords for one address.'],
            'login_staff' => ['Staff member logged in', 'off', null],
            'role_changed' => ['Admin or other role given or removed', 'now', null],
            'impersonate' => ['Staff member used "Log in as"', 'now', null],
            'protection' => ['Copy, print or screen tool attempts', 'daily', 'Counted per learner per day.'],
            'session_kicked' => ['Account used on a second device', 'daily', null],
            'settings_changed' => ['Settings changed', 'now', null],
            'api_token' => ['API token made or removed', 'now', null],
            'content_changed' => ['Pages, posts, designs or programmes edited', 'off', null],
        ]],
        'system' => ['Website health', [
            'todo' => ['Work still waiting for ACPM', 'daily', 'Assignments, essays, EFT orders, requests and reviews nobody has handled.'],
            'backup_failed' => ['Backup failed or too old', 'now', null],
            'backup_done' => ['Backup made', 'off', null],
            'storage_failed' => ['Files could not be sent to Bunny', 'now', 'They stay on the hosting and are sent later.'],
            'glueup_failed' => ['Glue Up update failed', 'now', null],
            'webhook_failed' => ['Link to another system failed', 'daily', 'A webhook did not get a good answer.'],
            'site_error' => ['Error on the website', 'daily', 'Each error once a day, without personal details.'],
            'cron_stopped' => ['Scheduled tasks stopped', 'now', 'The cron job in cPanel has not run for an hour.'],
            'update_installed' => ['Website update installed', 'now', null],
        ]],
    ];

    /** @return array{0: string, 1: string, 2: ?string}|null */
    public static function find(string $event): ?array
    {
        foreach (self::GROUPS as [, $events]) {
            if (isset($events[$event])) {
                return $events[$event];
            }
        }

        return null;
    }

    public static function groupOf(string $event): ?string
    {
        foreach (self::GROUPS as $key => [, $events]) {
            if (isset($events[$event])) {
                return $key;
            }
        }

        return null;
    }

    public static function label(string $event): string
    {
        return self::find($event)[0] ?? ($event === 'test' ? 'Test' : $event);
    }

    /** @return array<string, array<string, string>> for a grouped select */
    public static function options(): array
    {
        return collect(self::GROUPS)->mapWithKeys(fn ($g) => [$g[0] => array_map(fn ($e) => $e[0], $g[1])])->all();
    }
}
