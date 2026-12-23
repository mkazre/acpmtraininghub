<?php

namespace App\Models;

use App\Support\Vat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Order extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected $casts = ['billing' => 'array', 'gateway_payload' => 'array', 'paid_at' => 'datetime'];

    public const STATUSES = ['pending' => 'Pending payment', 'paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded', 'partially_refunded' => 'Partially refunded'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'total_cents', 'gateway_ref'])->logOnlyDirty();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function refundedCents(): int
    {
        return (int) $this->refunds()->sum('amount_cents');
    }

    /** "VAT included (15%)", "VAT (15%)", or nothing when no VAT was charged. Old orders had 15% inside the price. */
    public function vatLabel(): ?string
    {
        return Vat::totalLabel((int) $this->vat_cents, (int) $this->vat_added_cents, $this->vat_rate ?? 15);
    }
}
