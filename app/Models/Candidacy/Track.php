<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A development track that runs alongside workplace experience. */
class Track extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_tracks';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'has_sessions' => 'boolean'];

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class, 'track_id')->ordered();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'track_id');
    }

    public function label(): string
    {
        return trim(($this->number ? $this->number.' · ' : '').$this->title);
    }
}
