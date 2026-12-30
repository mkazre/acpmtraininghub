<?php

namespace App\Models\Candidacy;

use App\Models\Course;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A learning module (e.g. Form 04 section A or B), optionally linked to a programme on the Training Hub. */
class Module extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_modules';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'competency_ids' => 'array'];

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function label(): string
    {
        return trim(($this->section ? $this->section.' · ' : '').$this->title);
    }
}
