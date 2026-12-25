<?php

namespace App\Services\Commerce;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Product;
use App\Support\Vat;
use Illuminate\Support\Str;

class CartService
{
    public function current(bool $create = true): ?Cart
    {
        $user = auth()->user();
        $sid = session()->getId();

        $cart = $user
            ? Cart::where('user_id', $user->id)->latest()->first()
            : Cart::where('session_id', $sid)->whereNull('user_id')->latest()->first();

        if (! $cart && $create) {
            $cart = Cart::create(['user_id' => $user?->id, 'session_id' => $sid]);
        }

        return $cart?->load(['items.product.course', 'coupon']);
    }

    /** Merge a guest cart into the user cart after login/registration. */
    public function mergeGuestCart(string $oldSessionId, int $userId): void
    {
        $guest = Cart::where('session_id', $oldSessionId)->whereNull('user_id')->first();
        if (! $guest) {
            return;
        }
        $userCart = Cart::firstOrCreate(['user_id' => $userId], ['session_id' => session()->getId()]);
        foreach ($guest->items as $item) {
            $existing = $userCart->items()->where('product_id', $item->product_id)->first();
            $existing ? $existing->increment('quantity', $item->quantity) : $userCart->items()->create($item->only('product_id', 'quantity'));
        }
        if ($guest->coupon_id && ! $userCart->coupon_id) {
            $userCart->update(['coupon_id' => $guest->coupon_id]);
        }
        $guest->delete();
    }

    public function add(Product $product, int $qty = 1): Cart
    {
        $cart = $this->current();
        $item = $cart->items()->where('product_id', $product->id)->first();
        if ($item) {
            // single-seat course products stay at qty 1; seat products accumulate
            $item->update(['quantity' => in_array($product->type, ['seats', 'tokens']) ? $item->quantity + $qty : 1]);
        } else {
            $cart->items()->create(['product_id' => $product->id, 'quantity' => in_array($product->type, ['seats', 'tokens']) ? max(1, $qty) : 1]);
        }

        return $cart->fresh(['items.product', 'coupon']);
    }

    /** Puts a programme in the cart at its current price. */
    public function addCourse(Course $course): Cart
    {
        $product = Product::firstOrCreate(
            ['course_id' => $course->id, 'type' => 'course'],
            ['name' => $course->title, 'slug' => Str::slug($course->slug.'-programme'), 'price_cents' => $course->price_cents, 'member_price_cents' => $course->member_price_cents, 'sale_price_cents' => $course->sale_price_cents]
        );
        // keep product price in sync with the course
        $product->update(['name' => $course->title, 'price_cents' => $course->price_cents, 'member_price_cents' => $course->member_price_cents, 'sale_price_cents' => $course->sale_price_cents]);

        return $this->add($product);
    }

    public function updateQuantity(int $itemId, int $qty): void
    {
        $cart = $this->current();
        $item = $cart->items()->findOrFail($itemId);
        $qty <= 0 ? $item->delete() : $item->update(['quantity' => in_array($item->product->type, ['seats', 'tokens']) ? $qty : 1]);
    }

    public function remove(int $itemId): void
    {
        $this->current()->items()->whereKey($itemId)->delete();
    }

    public function applyCoupon(string $code): ?string
    {
        $cart = $this->current();
        $coupon = Coupon::where('code', strtoupper(trim($code)))->first();
        if (! $coupon) {
            return 'That coupon code was not recognised.';
        }
        $totals = $this->totals($cart, $coupon);
        if ($err = $coupon->validationError($totals['subtotal'], auth()->user())) {
            return $err;
        }
        $cart->update(['coupon_id' => $coupon->id]);

        return null;
    }

    public function removeCoupon(): void
    {
        $this->current()?->update(['coupon_id' => null]);
    }

    /**
     * Each line follows its programme's VAT choice: VAT inside the price, VAT added on top, or none.
     * A coupon is shared over the lines it applies to before VAT is worked out.
     */
    public function totals(?Cart $cart, ?Coupon $coupon = null): array
    {
        $user = auth()->user();
        $lines = [];
        $subtotal = 0;
        $eligible = 0;
        $coupon ??= $cart?->coupon;

        foreach ($cart?->items ?? [] as $item) {
            $unit = $item->product->priceFor($user);
            $line = $unit * $item->quantity;
            $subtotal += $line;
            $covered = ! $coupon || empty($coupon->product_ids) || in_array($item->product_id, array_map('intval', $coupon->product_ids));
            if ($covered) {
                $eligible += $line;
            }
            $lines[] = ['item' => $item, 'unit' => $unit, 'total' => $line, 'vat_mode' => Vat::forProduct($item->product), 'covered' => $covered];
        }

        $discount = 0;
        if ($coupon && ! $coupon->validationError($subtotal, $user)) {
            $discount = min($eligible, $coupon->discountFor($eligible));
        }

        $rate = Vat::rate();
        $keep = $eligible > 0 ? ($eligible - $discount) / $eligible : 1; // share of a covered line left after the coupon
        $vat = 0.0;
        $added = 0.0;
        foreach ($lines as $line) {
            $paid = $line['total'] * ($line['covered'] ? $keep : 1);
            if ($line['vat_mode'] === 'inclusive') {
                $vat += $paid - $paid / (1 + $rate);
            } elseif ($line['vat_mode'] === 'exclusive') {
                $vat += $paid * $rate;
                $added += $paid * $rate;
            }
        }
        $added = (int) round($added);

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => max(0, $subtotal - $discount) + $added,
            'vat' => (int) round($vat),
            'vat_added' => $added,
            'vat_rate' => round($rate * 100, 2),
            'vat_label' => Vat::totalLabel((int) round($vat), $added),
            'coupon' => $discount > 0 ? $coupon : null,
        ];
    }

    public function count(): int
    {
        return (int) ($this->current(false)?->items->sum('quantity') ?? 0);
    }
}
