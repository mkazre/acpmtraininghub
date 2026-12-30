<?php

namespace App\Models;

use App\Models\Candidacy\ProgrammeForm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormSubmission extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime', 'files' => 'array', 'staff_data' => 'array', 'reviewed_at' => 'datetime'];

    public const STATUSES = ['submitted' => 'Awaiting review', 'returned' => 'Returned', 'accepted' => 'Accepted', 'superseded' => 'Replaced by a newer version'];

    public function form(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class, 'form_definition_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function candidacyForm(): BelongsTo
    {
        return $this->belongsTo(ProgrammeForm::class, 'candidacy_form_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
