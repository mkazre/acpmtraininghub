<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['product_ids' => 'array', 'starts_at' => 'datetime', 'expires_at' => 'datetime', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(fn (Coupon $c) => $c->code = strtoupper(trim($c->code)));
    }

    public function validationError(int $subtotalCents, ?User $user = null): ?string
    {
        if (! $this->is_active) {
            return 'This coupon is not active.';
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'This coupon is not valid yet.';
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'This coupon has expired.';
        }
        if ($this->max_uses && $this->used_count >= $this->max_uses) {
            return 'This coupon has reached its usage limit.';
        }
        if ($this->min_subtotal_cents && $subtotalCents < $this->min_subtotal_cents) {
            return 'Your cart total is below the minimum for this coupon.';
        }
        if ($user && $this->max_uses_per_user) {
            $used = Order::where('user_id', $user->id)->where('coupon_id', $this->id)->where('status', 'paid')->count();
            if ($used >= $this->max_uses_per_user) {
                return 'You have already used this coupon.';
            }
        }

        return null;
    }

    public function discountFor(int $eligibleCents): int
    {
        return $this->type === 'percent'
            ? (int) round($eligibleCents * min(100, $this->value) / 100)
            : min($eligibleCents, $this->value);
    }
}
