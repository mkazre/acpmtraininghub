<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected $casts = ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Returns [model, plainTextToken]; the plain token is shown once. */
    public static function issue(User $user, string $name, array $abilities = ['read']): array
    {
        $plain = 'acpm_'.Str::random(48);
        $model = static::create(['user_id' => $user->id, 'name' => $name, 'token' => hash('sha256', $plain), 'abilities' => $abilities]);

        return [$model, $plain];
    }

    public static function findValid(?string $plain): ?self
    {
        if (! $plain) {
            return null;
        }
        $t = static::where('token', hash('sha256', $plain))->first();
        if (! $t || ($t->expires_at && $t->expires_at->isPast())) {
            return null;
        }
        $t->forceFill(['last_used_at' => now()])->saveQuietly();

        return $t;
    }
}
