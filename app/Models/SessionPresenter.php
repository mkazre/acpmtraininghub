<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A presenter or co-presenter booked for a session, with their profile as shown to candidates. */
class SessionPresenter extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['show_publicly' => 'boolean', 'delivered_at' => 'datetime'];

    public const STATUSES = ['pending' => 'Awaiting ACPM review', 'confirmed' => 'Confirmed', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'form_submission_id');
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    /** The photo, readable by anyone, as presenters agreed to it being shown. */
    public function photoUrl(): ?string
    {
        return $this->photo_path && $this->show_publicly ? route('presenters.photo', $this) : null;
    }
}
