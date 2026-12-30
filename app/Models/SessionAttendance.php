<?php

namespace App\Models;

use App\Services\ProgrammeSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionAttendance extends Model
{
    protected $table = 'session_attendance';

    protected $guarded = ['id'];

    protected $casts = ['marked_at' => 'datetime', 'attended' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn (SessionAttendance $a) => app(ProgrammeSessions::class)->syncAttendance($a));
    }

    public function liveSession(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
