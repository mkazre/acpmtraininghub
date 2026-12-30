<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Model;

/** What happens next for a Council registration status: active, former, never registered or unsure. */
class Route extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_routes';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'can_plan' => 'boolean', 'statutory_hold' => 'boolean'];

    public static function for(?string $status): ?self
    {
        $status = mb_strtolower(trim((string) $status));

        return $status === '' ? null : static::live()->ordered()->get()->first(fn (self $r) => mb_strtolower(trim($r->council_status)) === $status);
    }
}
