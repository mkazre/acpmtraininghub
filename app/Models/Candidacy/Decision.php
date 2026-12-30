<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Model;

/** A decision ACPM can record after reviewing the intake form, and what it sets in motion. */
class Decision extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_decisions';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'reopen_intake' => 'boolean'];

    public const EFFECTS = [
        'release' => 'Release the development plan (Form 02)',
        'return' => 'Return to the candidate for more information',
        'refer' => 'Refer for Council clarification',
        'other' => 'Record only',
    ];
}
