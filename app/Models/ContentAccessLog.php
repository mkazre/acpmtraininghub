<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentAccessLog extends Model
{
    protected $table = 'content_access_log';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $event, ?string $subject = null): void
    {
        rescue(fn () => static::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'subject' => $subject,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 250),
        ]), null, false);
    }
}
