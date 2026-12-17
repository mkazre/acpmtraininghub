<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** The email behind App\Services\StaffAlerts. Never queued: the service keeps track of what was sent. */
class StaffAlertMail extends Notification
{
    /** @param array<int, array{title: ?string, lines: array, url: ?string}> $blocks */
    public function __construct(public string $subject, public array $blocks, public ?string $replyTo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(Str::limit(preg_replace('/\s+/', ' ', $this->subject), 180))
            ->greeting(new HtmlString(self::plain($this->subject)))
            ->salutation('This message was sent automatically by the ACPM Training Hub.');
        if ($this->replyTo && filter_var($this->replyTo, FILTER_VALIDATE_EMAIL)) {
            $mail->replyTo($this->replyTo);
        }
        $single = count($this->blocks) === 1;
        foreach ($this->blocks as $block) {
            if ($block['title'] && ! $single) {
                $mail->line(new HtmlString('**'.self::plain($block['title']).'**'));
            }
            foreach ($block['lines'] as $line) {
                $mail->line(new HtmlString(nl2br(self::plain((string) $line), false)));
            }
            if ($block['url'] && ! $single) {
                $mail->line(new HtmlString('[Open in admin]('.str_replace([' ', ')'], ['%20', '%29'], e($block['url'])).')'));
            }
        }
        if ($single && $this->blocks[0]['url']) {
            $mail->action('Open in admin', $this->blocks[0]['url']);
        } else {
            $mail->action('Open the admin panel', url('/admin'));
        }
        $mail->line(new HtmlString('Choose which messages you get under System, Notifications in the admin panel.'));

        return $mail;
    }

    /** Names and messages are typed by visitors: they must not become links or formatting in a staff email. */
    private static function plain(string $text): string
    {
        return preg_replace_callback('/[&<>"\'\[\]()*_`#~|\\\\!]/', fn ($m) => '&#'.ord($m[0]).';', trim($text));
    }
}
