<?php

namespace App\Services\Candidacy;

use App\Models\Setting;

/**
 * The wording of every Structured Candidacy email. ACPM can change each one under Structured Candidacy, Settings.
 * {name}, {reference}, {candidate}, {item}, {reason}, {due}, {decision}, {message} are filled in when sent.
 */
class Messages
{
    public const DEFAULTS = [
        'intake_received' => ['subject' => 'We received your candidacy intake form', 'body' => "Dear {name}\n\nThank you for submitting your intake and registration profile. Your case reference is {reference}.\n\nACPM will verify your details and confirm your route. You can follow your progress under My candidacy."],
        'decision' => ['subject' => 'Update on your candidacy: {decision}', 'body' => "Dear {name}\n\n{message}\n\n{reason}"],
        'returned' => ['subject' => 'Please update: {item}', 'body' => "Dear {name}\n\n{item} was returned to you with these comments:\n\n{reason}\n\nPlease make the changes and submit it again."],
        'accepted' => ['subject' => '{item} was {decision}', 'body' => "Dear {name}\n\n{item} was {decision}.\n\n{reason}"],
        'review_request' => ['subject' => 'Please review: {item} ({candidate})', 'body' => "Dear {name}\n\n{candidate} has submitted {item} for your review.\n\nPlease open it, record what you observed and your decision."],
        'assigned' => ['subject' => 'You have been assigned as {role} for {candidate}', 'body' => "Dear {name}\n\nACPM has assigned you as {role} for {candidate} on the Structured Candidacy Programme.\n\nYou can see the work assigned to you in your candidacy workspace."],
        'invite' => ['subject' => 'Your ACPM Training Hub access for the Structured Candidacy Programme', 'body' => "Dear {name}\n\nACPM has assigned you as {role} for {candidate}. An account was opened for you on the ACPM Training Hub.\n\nPlease set your password with the button below. The link works for 60 minutes; after that, use \"Forgot password\" on the login page."],
        'reminder' => ['subject' => 'Reminder: {item}', 'body' => "Dear {name}\n\nThis is a reminder about: {item}\nCandidate: {candidate}\nDue: {due}\n\nPlease attend to it or let ACPM know if anything is in the way."],
        'council' => ['subject' => 'Council update recorded on your candidacy', 'body' => "Dear {name}\n\nACPM recorded: {item}.\n\n{reason}"],
    ];

    public const LABELS = [
        'intake_received' => 'To the candidate, when the intake form arrives',
        'decision' => 'To the candidate, when ACPM records an intake decision',
        'returned' => 'To the candidate, when an item is returned',
        'accepted' => 'To the candidate, when an item is verified, reviewed or accepted',
        'review_request' => 'To the reviewer, when an item is waiting for them',
        'assigned' => 'To a mentor or supervisor who already has an account, when assigned',
        'invite' => 'To a new mentor or supervisor, with a link to set a password',
        'reminder' => 'Reminder about an action that is due or overdue',
        'council' => 'To the candidate, when a Council record is added',
    ];

    public static function get(string $key): array
    {
        $saved = (array) (Setting::get('candidacy_messages', [])[$key] ?? []);

        return array_filter($saved, fn ($v) => filled($v)) + (self::DEFAULTS[$key] ?? ['subject' => 'Structured Candidacy Programme', 'body' => '']);
    }

    /** @return array{subject: string, lines: list<string>} */
    public static function render(string $key, array $vars): array
    {
        $m = self::get($key);
        $fill = fn (string $text) => trim(preg_replace("/\n{3,}/", "\n\n", strtr($text, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all())));
        $body = $fill((string) $m['body']);
        $lines = array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/", $body))));
        // The first paragraph is the greeting
        $greeting = $lines && str_starts_with($lines[0], 'Dear ') ? array_shift($lines) : null;

        return ['subject' => $fill((string) $m['subject']), 'greeting' => $greeting, 'lines' => $lines];
    }
}
