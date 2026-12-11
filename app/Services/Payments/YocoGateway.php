<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Yoco Checkout API — https://developer.yoco.com/online/api-reference/checkout
 */
class YocoGateway implements PaymentGateway
{
    public function __construct(protected array $config) {}

    public function key(): string
    {
        return 'yoco';
    }

    public function label(): string
    {
        return 'Card payment (Yoco)';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['secret_key']);
    }

    public function initiate(Order $order): array
    {
        $res = Http::withToken($this->config['secret_key'])
            ->withHeaders(['Idempotency-Key' => 'order-'.$order->number])
            ->post('https://payments.yoco.com/api/checkouts', [
                'amount' => $order->total_cents,
                'currency' => 'ZAR',
                'successUrl' => route('checkout.return', ['order' => $order->number]),
                'cancelUrl' => route('checkout.cancel', ['order' => $order->number]),
                'failureUrl' => route('checkout.cancel', ['order' => $order->number, 'failed' => 1]),
                'metadata' => ['order_number' => $order->number],
            ])->throw()->json();

        $order->update(['gateway_ref' => $res['id'] ?? null]);

        return ['redirect' => $res['redirectUrl']];
    }

    public function handleNotification(Request $request): array
    {
        // Verify Svix-style webhook signature
        $secret = $this->config['webhook_secret'] ?? '';
        $id = $request->header('webhook-id');
        $ts = $request->header('webhook-timestamp');
        $sigs = (string) $request->header('webhook-signature');
        if ($secret) {
            $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret);
            $expected = base64_encode(hash_hmac('sha256', $id.'.'.$ts.'.'.$request->getContent(), $key, true));
            $ok = collect(explode(' ', $sigs))->contains(fn ($s) => hash_equals($expected, explode(',', $s, 2)[1] ?? ''));
            if (! $ok || abs(time() - (int) $ts) > 300) {
                return ['order' => null, 'status' => 'ignored', 'ref' => null, 'message' => 'Invalid webhook signature'];
            }
        }

        $payload = $request->json()->all();
        $meta = $payload['payload']['metadata'] ?? [];
        $order = Order::where('number', $meta['order_number'] ?? null)
            ->orWhere('gateway_ref', $meta['checkoutId'] ?? '__none__')->first();

        return [
            'order' => $order,
            'status' => match ($payload['type'] ?? '') {
                'payment.succeeded' => 'paid',
                'payment.failed' => 'failed',
                default => 'pending',
            },
            'ref' => $payload['payload']['id'] ?? null,
            'message' => $payload['type'] ?? null,
        ];
    }

    public function confirmReturn(Order $order, Request $request): ?string
    {
        return null;
    }
}
