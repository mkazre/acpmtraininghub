<?php

namespace App\Mail;

use App\Models\Campaign;
use App\Services\MarketingConsent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class CampaignMail extends Mailable
{
    public string $unsubscribe;

    public function __construct(public Campaign $campaign, string $email, public ?string $firstName = null)
    {
        $this->unsubscribe = MarketingConsent::url($email, 'no');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->campaign->subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribe.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.campaign', with: ['courses' => $this->campaign->courses()]);
    }
}
