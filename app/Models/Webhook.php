<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Webhook extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected $casts = ['events' => 'array', 'is_active' => 'boolean', 'last_sent_at' => 'datetime'];

    public const EVENTS = [
        'user.registered' => 'User registered',
        'enrolment.created' => 'Enrolment created',
        'course.completed' => 'Programme completed',
        'certificate.issued' => 'Certificate issued',
        'order.paid' => 'Order paid',
        'quiz.submitted' => 'Quiz submitted',
        'form.submitted' => 'Form submitted',
    ];

    protected static function booted(): void
    {
        static::creating(fn (Webhook $w) => $w->secret ??= Str::random(40));
    }

    /** Fire an event to every subscribed webhook (queued, HMAC-SHA256 signed). */
    public static function dispatchEvent(string $event, array $payload): void
    {
        rescue(function () use ($event, $payload) {
            static::where('is_active', true)->get()
                ->filter(fn ($w) => in_array($event, $w->events ?? []) || in_array('*', $w->events ?? []))
                ->each(fn ($w) => dispatch(function () use ($w, $event, $payload) {
                    $body = json_encode(['event' => $event, 'sent_at' => now()->toIso8601String(), 'data' => $payload]);
                    $res = Http::timeout(10)->withHeaders([
                        'Content-Type' => 'application/json',
                        'X-ACPM-Event' => $event,
                        'X-ACPM-Signature' => hash_hmac('sha256', $body, $w->secret),
                    ])->withBody($body, 'application/json')->post($w->url);
                    $w->forceFill(['last_sent_at' => now(), 'last_status' => $res->status()])->saveQuietly();
                }));
        }, null, false);
    }
}
