<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Model;

/** A competency area candidates are assessed against. Activities can differ per stream. */
class Competency extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_competencies';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'streams' => 'array'];

    public function appliesTo(?string $stream): bool
    {
        $streams = array_filter((array) $this->streams);

        return ! $streams || ! $stream || in_array($stream, $streams, true);
    }

    public function activitiesFor(?string $stream): ?string
    {
        return match ($stream) {
            'CM' => $this->cm_activities,
            'CPM' => $this->cpm_activities,
            default => trim(($this->cm_activities ? 'CM: '.$this->cm_activities : '')."\n".($this->cpm_activities ? 'CPM: '.$this->cpm_activities : '')) ?: null,
        };
    }

    public function label(): string
    {
        return trim(($this->code ? $this->code.' · ' : '').$this->title);
    }
}
