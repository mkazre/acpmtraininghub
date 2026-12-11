<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormDefinition extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['fields' => 'array', 'notify_emails' => 'array', 'is_active' => 'boolean'];

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }
}
