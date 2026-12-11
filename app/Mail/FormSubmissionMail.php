<?php

namespace App\Mail;

use App\Models\FormSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FormSubmissionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public FormSubmission $submission) {}

    public function envelope(): Envelope
    {
        $email = $this->submission->data['email'] ?? null;

        return new Envelope(
            subject: 'New '.$this->submission->form->name.' submission',
            replyTo: $email ? [new Address($email, $this->submission->data['name'] ?? null)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.form-submission');
    }
}
