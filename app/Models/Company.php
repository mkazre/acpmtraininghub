<?php

namespace App\Models;

use App\Services\Memberships;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** A corporate account: one main contact, linked staff, and tokens to hand out. */
class Company extends Model
{
    public const STATUSES = ['active' => 'Active', 'pending' => 'Waiting for ACPM', 'suspended' => 'Suspended'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active', 'is_listed' => true];

    protected $casts = ['is_listed' => 'boolean', 'member_since' => 'datetime', 'synced_at' => 'datetime',
        'membership_expires_at' => 'date', 'membership_left_at' => 'date', 'glueup_aliases' => 'array', 'is_sponsor' => 'boolean', 'glueup_created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (Company $c) {
            $c->search_name = Str::limit(self::normalise($c->name), 250, '');
            $c->contact_email = $c->contact_email ? strtolower(trim($c->contact_email)) : null;
            if ($c->membership_status && ($c->membership_expires_at || $c->membership_left_at)) {
                $c->membership_status = Memberships::statusFor($c->membership_expires_at, $c->membership_left_at);
            }
        });
    }

    /** "Murray & Roberts (Pty) Ltd" and "MURRAY AND ROBERTS" both become "murray and roberts". */
    public static function normalise(string $name): string
    {
        $plain = preg_replace('/[^a-z0-9]+/', ' ', str_replace('&', ' and ', strtolower(Str::ascii($name))));
        $short = trim(preg_replace('/\b(pty|ltd|limited|proprietary|cc|npc|npo|soc|inc|incorporated)\b/', ' ', $plain));

        return trim(preg_replace('/\s+/', ' ', $short !== '' ? $short : $plain));
    }

    /** Companies with a similar name, best match first. */
    public static function similarTo(string $name, int $limit = 6): Collection
    {
        $needle = self::normalise($name);
        if (mb_strlen($needle) < 3) {
            return collect();
        }

        return self::where('is_listed', true)->where('status', 'active')->get(['id', 'name', 'search_name'])
            ->map(function (Company $c) use ($needle) {
                similar_text($needle, $c->search_name, $percent);
                $c->match = $c->search_name === $needle ? 1000 : (str_starts_with($c->search_name, $needle) ? 500 : (str_contains($c->search_name, $needle)
                    || (mb_strlen($c->search_name) > 3 && str_contains(' '.$needle.' ', ' '.$c->search_name.' ')) ? 300 : 0)) + $percent;

                return $c;
            })
            ->filter(fn (Company $c) => $c->match >= 72)->sortByDesc('match')->take($limit)->values();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(TokenBatch::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    /** Corporate members and companies that use the Training Hub, as opposed to names that only came with contacts from Glue Up. */
    public function scopeAccounts(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('source', '!=', 'import')->orWhereNotNull('membership_status')->orWhereNotNull('contact_user_id')->orWhereNotNull('contact_email')->orWhereHas('batches'));
    }

    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('contact_user_id', $user->id)
            ->orWhereHas('members', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active')->where('can_manage', true)));
    }

    /** Addresses that may approve staff: the main contact and any extra managers. */
    public function managerEmails(): Collection
    {
        return collect([$this->contact?->email ?? $this->contact_email])
            ->merge($this->members()->where('status', 'active')->where('can_manage', true)->whereNotNull('user_id')->with('user')->get()->pluck('user.email'))
            ->filter()->map(fn ($e) => strtolower($e))->unique()->values();
    }

    /** @return array{total: int, available: int, assigned: int, used: int} */
    public function tokenSummary(): array
    {
        $batches = $this->batches()->get();

        return [
            'total' => (int) $batches->whereNull('voided_at')->sum('quantity'),
            'available' => (int) $batches->sum(fn (TokenBatch $b) => $b->available()),
            'assigned' => (int) $batches->sum(fn (TokenBatch $b) => $b->assigned()),
            'used' => AccessGrantUse::whereHas('grant', fn ($q) => $q->where('company_id', $this->id))->count(),
        ];
    }
}
