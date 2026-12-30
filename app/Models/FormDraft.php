<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A form a learner saved to finish later. */
class FormDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'files' => 'array'];

    public function form(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class, 'form_definition_id');
    }
}
