<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'cpd_credits' => 'float', 'details' => 'array'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    public function getPublicVerifyUrlAttribute(): string
    {
        return route('certificates.verify', $this->number);
    }
}
