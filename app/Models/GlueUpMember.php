<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person in ACPM's Glue Up membership directory, copied here by GlueUpSync. */
class GlueUpMember extends Model
{
    protected $table = 'glueup_members';

    protected $guarded = ['id'];

    protected $casts = ['member_since' => 'datetime', 'synced_at' => 'datetime', 'is_active' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
