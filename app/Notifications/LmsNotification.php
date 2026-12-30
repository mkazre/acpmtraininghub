<?php

namespace App\Notifications;

use App\Models\NotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One branded notification for every LMS event: enrolled, course_completed, quiz_result,
 * assignment_graded, certificate_issued, drip_unlocked, access_expiring, order_paid, etc.
 * Admins can switch individual types off under Settings → Notifications.
 */
class LmsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPES = [
        'enrolled' => 'Enrolment confirmation',
        'lesson_completed' => 'Lesson completed',
        'course_completed' => 'Programme completed',
        'quiz_result' => 'Quiz result',
        'assignment_graded' => 'Assignment graded',
        'certificate_issued' => 'Certificate issued',
        'drip_unlocked' => 'Drip content unlocked',
        'access_expiring' => 'Access expiring soon',
        'order_paid' => 'Order receipt / tax invoice',
        'order_failed' => 'Payment failed',
        'group_added' => 'Added to a group',
        'inactivity_nudge' => 'Inactivity reminder',
        'cart_reminder' => 'Abandoned cart reminder',
        'access_granted' => 'Given access to programmes',
        'membership_renewal' => 'ACPM membership renewal reminder',
        'company_update' => 'Company approved or declined a request',
        'candidacy' => 'Structured Candidacy Programme updates, review requests and reminders',
    ];

    public function __construct(public string $type, public array $data) {}

    public function via(object $notifiable): array
    {
        $disabled = (array) setting('disabled_notifications', []);

        return in_array($this->type, $disabled) ? [] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $msg = (new MailMessage)
            ->subject($this->data['subject'] ?? 'ACPM Training Hub')
            ->greeting($this->data['heading'] ?? 'Hello '.($notifiable->first_name ?? ''))
            ->salutation('Regards, the ACPM Training Hub team');

        foreach (array_filter($this->data['lines'] ?? []) as $line) {
            $msg->line($line);
        }
        if (! empty($this->data['action'])) {
            $msg->action($this->data['action'][0], $this->data['action'][1]);
        }
        if (! empty($this->data['attach']) && is_file($this->data['attach']['path'])) {
            $msg->attach($this->data['attach']['path'], ['as' => $this->data['attach']['as'] ?? null, 'mime' => 'application/pdf']);
        }

        NotificationLog::create([
            'user_id' => $notifiable->id ?? null,
            'type' => $this->type,
            'subject' => $this->data['subject'] ?? null,
            'recipient' => $notifiable->email ?? null,
            'meta' => $this->data['meta'] ?? null, // e.g. lesson/cart ids, so scheduled jobs never send twice
        ]);

        return $msg;
    }
}
