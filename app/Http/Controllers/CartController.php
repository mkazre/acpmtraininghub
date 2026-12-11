<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Course;
use App\Models\Product;
use App\Services\Commerce\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CartController extends Controller
{
    public function __construct(protected CartService $cart) {}

    public function show()
    {
        $cart = $this->cart->current();

        return view('commerce.cart', ['cart' => $cart, 'totals' => $this->cart->totals($cart)]);
    }

    public function add(Request $request, Product $product)
    {
        abort_unless($product->is_active, 404);
        $this->cart->add($product, max(1, (int) $request->input('quantity', 1)));

        return redirect()->route('cart')->with('success', '“'.$product->name.'” was added to your cart.');
    }

    /** "Enrol now" on a paid course: find or create its product, add to cart. */
    public function addCourse(Request $request, Course $course)
    {
        abort_unless($course->isPurchasable(), 404);
        if ($request->user() && app(\App\Services\EnrolmentService::class)->enrolment($request->user(), $course)?->isActive() && ! $request->boolean('gift')) {
            return redirect()->route('courses.resume', $course)->with('info', 'You are already enrolled in this programme.');
        }
        $product = Product::firstOrCreate(
            ['course_id' => $course->id, 'type' => 'course'],
            ['name' => $course->title, 'slug' => Str::slug($course->slug.'-programme'), 'price_cents' => $course->price_cents, 'member_price_cents' => $course->member_price_cents, 'sale_price_cents' => $course->sale_price_cents]
        );
        // keep product price in sync with the course
        $product->update(['name' => $course->title, 'price_cents' => $course->price_cents, 'member_price_cents' => $course->member_price_cents, 'sale_price_cents' => $course->sale_price_cents]);
        $this->cart->add($product);

        return redirect()->route($request->boolean('gift') ? 'cart' : 'checkout')->with('success', $request->boolean('gift') ? 'Added to cart. Set the number of seats or gift details below.' : null);
    }

    public function update(Request $request, CartItem $item)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:500']);
        abort_unless($item->cart_id === $this->cart->current()->id, 404);
        if ($data['quantity'] > 1 && $item->product->type === 'course') {
            // buying more than one seat of a course turns it into a team purchase
            $item->update(['quantity' => $data['quantity']]);
        } else {
            $this->cart->updateQuantity($item->id, $data['quantity']);
        }

        return back();
    }

    public function remove(CartItem $item)
    {
        abort_unless($item->cart_id === $this->cart->current()->id, 404);
        $this->cart->remove($item->id);

        return back()->with('success', 'Item removed.');
    }

    public function coupon(Request $request)
    {
        $request->validate(['code' => 'required|string|max:40']);
        $error = $this->cart->applyCoupon($request->input('code'));

        return back()->with($error ? 'error' : 'success', $error ?? 'Coupon applied.');
    }

    public function removeCoupon()
    {
        $this->cart->removeCoupon();

        return back();
    }
}
