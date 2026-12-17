<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Models\Webhook;
use App\Notifications\LmsNotification;
use App\Services\Commerce\CartService;
use App\Services\Commerce\OrderService;
use App\Services\EnrolmentService;
use App\Services\Payments\PaymentManager;
use App\Support\AlertHooks;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CheckoutController extends Controller
{
    public function __construct(protected CartService $cart, protected OrderService $orders, protected PaymentManager $payments) {}

    public function show(Request $request)
    {
        $cart = $this->cart->current();
        if (! $cart || $cart->items->isEmpty()) {
            return redirect()->route('cart');
        }

        return view('commerce.checkout', [
            'cart' => $cart,
            'totals' => $this->cart->totals($cart),
            'gateways' => $this->payments->available(),
            'user' => $request->user(),
        ]);
    }

    public function place(Request $request)
    {
        $cart = $this->cart->current();
        abort_if(! $cart || $cart->items->isEmpty(), 422, 'Your cart is empty.');
        $user = $request->user();

        $rules = [
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:40',
            'company' => 'nullable|string|max:120',
            'vat_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:500',
            'gateway' => 'required|in:'.$this->payments->available()->keys()->implode(','),
            'terms' => 'accepted',
            'gift' => 'array',
            'gift.*.email' => 'nullable|email',
            'gift.*.name' => 'nullable|string|max:120',
            'gift.*.message' => 'nullable|string|max:500',
        ];
        if (! $user) {
            $rules['email'] .= '|unique:users,email';
            $rules['password'] = ['required', 'confirmed', Password::min(8)->letters()->numbers()];
        }
        $data = $request->validate($rules, ['email.unique' => 'An account with this email already exists. Please log in first.', 'terms.accepted' => 'Please accept the terms to continue.']);

        // Guest checkout creates an account
        if (! $user) {
            $user = User::create([
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
                'email' => strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'company' => $data['company'] ?? null,
                'password' => Hash::make($data['password']),
            ]);
            $user->assignRole('learner');
            event(new Registered($user));
            $guestSession = $request->session()->getId();
            Auth::login($user);
            $request->session()->regenerate();
            $user->forceFill(['active_session_id' => $request->session()->getId()])->saveQuietly();
            $this->cart->mergeGuestCart($guestSession, $user->id);
            $cart = $this->cart->current();
        }

        $billing = collect($data)->only(['first_name', 'last_name', 'email', 'phone', 'company', 'vat_number', 'address'])->all();
        $order = $this->orders->createFromCart($cart, $user, $billing, $data['gateway']);

        // Gift details per cart line
        foreach ($order->items as $i => $item) {
            $g = $data['gift'][$item->product_id] ?? null;
            if ($g && ! empty($g['email']) && $item->product?->type !== 'tokens') {
                $item->update(['gift_recipient_email' => strtolower($g['email']), 'gift_recipient_name' => $g['name'] ?? null, 'gift_message' => $g['message'] ?? null, 'gift_code' => Str::upper(Str::random(10))]);
            }
        }

        // Free orders (100% coupon) complete instantly
        if ($order->total_cents === 0) {
            $this->completePaid($order, 'free');

            return redirect()->route('checkout.return', ['order' => $order->number]);
        }

        return redirect()->route('checkout.pay', $order);
    }

    public function pay(Request $request, Order $order)
    {
        abort_unless($request->user() && $order->user_id === $request->user()->id, 404);
        if ($order->status === 'paid') {
            return redirect()->route('checkout.return', ['order' => $order->number]);
        }
        $gateway = $this->payments->get($order->gateway);
        abort_unless($gateway && $gateway->isConfigured(), 422, 'Payment method unavailable.');

        try {
            $result = $gateway->initiate($order);
        } catch (\Throwable $e) {
            Log::error('Payment initiation failed', ['order' => $order->number, 'error' => $e->getMessage()]);
            AlertHooks::raise('payment_error', 'A buyer could not reach the payment page', [
                'Order '.$order->number.' for '.money($order->total_cents).' by '.$request->user()->name.' ('.$request->user()->email.').',
                'Payment provider: '.$order->gateway.'. The details are in the log on the server.',
            ], url('/admin/orders/'.$order->number), ['dedupe' => $order->gateway, 'hours' => 2]);

            return redirect()->route('checkout')->with('error', 'We could not reach the payment provider. Please try again or choose another payment method.');
        }

        if (isset($result['redirect'])) {
            return redirect()->away($result['redirect']);
        }

        return view('commerce.redirect', ['action' => $result['form']['action'], 'fields' => $result['form']['fields'], 'order' => $order]);
    }

    public function return(Request $request)
    {
        $order = Order::where('number', $request->query('order'))->firstOrFail();
        abort_unless($request->user() && ($order->user_id === $request->user()->id), 404);

        if ($order->status !== 'paid' && ($gateway = $this->payments->get((string) $order->gateway))) {
            if ($gateway->confirmReturn($order, $request) === 'paid') {
                $this->completePaid($order, $order->gateway, $request->query('reference'));
            }
        }

        return view('commerce.order-received', ['order' => $order->fresh(['items.product.course', 'items.group'])]);
    }

    public function cancel(Request $request)
    {
        $order = Order::where('number', $request->query('order'))->first();
        if ($order && $request->boolean('failed')) {
            $this->orders->markFailed($order, 'Payment was declined');
        }

        return redirect()->route('checkout')->with('warning', 'Payment was not completed. Your cart has been kept, so you can try again.');
    }

    /** ITN / webhook endpoint. */
    public function notify(Request $request, string $gateway)
    {
        $driver = $this->payments->get($gateway);
        abort_unless($driver, 404);
        $result = $driver->handleNotification($request);

        PaymentEvent::create([
            'order_id' => $result['order']?->id,
            'gateway' => $gateway,
            'event' => (string) ($result['message'] ?? $result['status']),
            'verified' => $result['status'] !== 'ignored',
            'payload' => $request->all(),
        ]);

        if ($result['order'] && $result['status'] === 'paid') {
            $this->completePaid($result['order'], $gateway, $result['ref'], $request->all());
        } elseif ($result['order'] && $result['status'] === 'failed') {
            $this->orders->markFailed($result['order'], (string) $result['message'], $request->all());
        }

        return response('OK', 200);
    }

    protected function completePaid(Order $order, string $gateway, ?string $ref = null, array $payload = []): void
    {
        $order = $this->orders->markPaid($order, $ref, $payload);
        Webhook::dispatchEvent('order.paid', ['number' => $order->number, 'email' => $order->user?->email, 'total' => $order->total_cents / 100]);

        // Send gift codes to recipients (gift items are not enrolled to the buyer)
        foreach ($order->items()->whereNotNull('gift_code')->whereNull('gift_redeemed_at')->get() as $item) {
            Notification::route('mail', $item->gift_recipient_email)->notify(new LmsNotification('enrolled', [
                'subject' => $order->user->first_name.' has given you a programme on the ACPM Training Hub',
                'heading' => 'You have received a gift',
                'lines' => [
                    $order->user->name.' has given you access to “'.$item->name.'”.',
                    $item->gift_message ? '“'.$item->gift_message.'”' : null,
                    'Create a free account or log in with this email address, then use the button below to claim it.',
                ],
                'action' => ['Claim your programme', route('gift.redeem', $item->gift_code)],
            ]));
        }
    }

    public function redeemGift(Request $request, string $code)
    {
        $item = OrderItem::where('gift_code', $code)->with('order', 'product')->firstOrFail();
        abort_unless($item->order->status === 'paid', 404);
        if ($item->gift_redeemed_at) {
            return redirect()->route('my-learning')->with('info', 'This gift has already been claimed.');
        }
        foreach ($item->product->grantedCourses() as $course) {
            app(EnrolmentService::class)->enrol($request->user(), $course, 'purchase', ['order_id' => $item->order_id]);
        }
        $item->update(['gift_redeemed_at' => now()]);

        return redirect()->route('my-learning')->with('success', 'Your gift has been added to My learning. Enjoy!');
    }
}
