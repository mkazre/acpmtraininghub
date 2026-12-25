<?php

namespace App\Models;

use App\Support\FormEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormDefinition extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['fields' => 'array', 'notify_emails' => 'array', 'is_active' => 'boolean', 'settings' => 'array'];

    /** Whether this learner still has to fill the form in before going on. */
    public function neededFrom(?User $user): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if (! $user) {
            return true;
        }

        return ! FormEngine::setting($this, 'remember') || ! $this->submissions()->where('user_id', $user->id)->exists();
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }
}
