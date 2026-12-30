<?php

namespace App\Models\Candidacy;

use App\Models\FormDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of the form and record register: which form applies, at which stage, who fills it in and who reviews it. */
class ProgrammeForm extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'status';

    protected $table = 'candidacy_forms';

    protected $guarded = ['id'];

    protected $casts = ['is_intake' => 'boolean', 'repeatable' => 'boolean', 'required' => 'boolean'];

    public const HANDLERS = [
        'form' => 'A form built under Website, Forms',
        'idp' => 'Development plan and gap assessment (built in)',
        'practical' => 'Practical experience evidence and logbook (built in)',
        'learning' => 'Learning record (built in)',
        'sessions' => 'Track sessions and attendance (built in)',
        'meetings' => 'Mentoring meetings and journal (built in)',
    ];

    public const PEOPLE = ['candidate' => 'Candidate', 'mentor' => 'Mentor', 'supervisor' => 'Workplace supervisor', 'coordinator' => 'ACPM coordinator'];

    public function form(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class, 'form_definition_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function label(): string
    {
        return trim($this->reference.' · '.$this->title, ' ·');
    }

    public static function intake(): ?self
    {
        return static::live()->where('is_intake', true)->whereNotNull('form_definition_id')->ordered()->first();
    }
}
