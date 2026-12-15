<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'sale_ends_at' => 'datetime', 'token_rules' => 'array'];

    public const TYPES = ['course' => 'Single programme', 'bundle' => 'Bundle of programmes', 'seats' => 'Company seats (group purchase)', 'tokens' => 'Company tokens (corporate accounts)'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'product_course');
    }

    /** All courses this product grants access to. */
    public function grantedCourses()
    {
        $courses = $this->courses()->get();
        if ($this->course) {
            $courses->prepend($this->course);
            if ($this->course->format === 'bundle') {
                $courses = $courses->merge($this->course->bundledCourses);
            }
        }

        return $courses->unique('id')->values();
    }

    public function priceFor(?User $user = null): int
    {
        $price = $this->price_cents;
        if ($this->sale_price_cents !== null && (! $this->sale_ends_at || $this->sale_ends_at->isFuture())) {
            $price = min($price, $this->sale_price_cents);
        }
        if ($user?->is_member && $this->member_price_cents !== null) {
            $price = min($price, $this->member_price_cents);
        }

        return $price;
    }

    public function getPriceLabelAttribute(): string
    {
        return Money::format($this->priceFor(auth()->user()));
    }
}
