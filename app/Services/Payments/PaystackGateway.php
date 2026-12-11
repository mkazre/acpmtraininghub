<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Paystack — https://paystack.com/docs/api/transaction/
 */
class PaystackGateway implements PaymentGateway
{
    public function __construct(protected array $config) {}

    public function key(): string
    {
        return 'paystack';
    }

    public function label(): string
    {
        return 'Card or EFT (Paystack)';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['secret_key']);
    }

    public function initiate(Order $order): array
    {
        $res = Http::withToken($this->config['secret_key'])
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $order->billing['email'] ?? $order->user->email,
                'amount' => $order->total_cents,
                'currency' => 'ZAR',
                'reference' => $order->number.'-'.time(),
                'callback_url' => route('checkout.return', ['order' => $order->number]),
                'metadata' => ['order_number' => $order->number],
            ])->throw()->json();

        $order->update(['gateway_ref' => $res['data']['reference'] ?? null]);

        return ['redirect' => $res['data']['authorization_url']];
    }

    public function handleNotification(Request $request): array
    {
        $sig = $request->header('x-paystack-signature');
        if (! hash_equals(hash_hmac('sha512', $request->getContent(), (string) $this->config['secret_key']), (string) $sig)) {
            return ['order' => null, 'status' => 'ignored', 'ref' => null, 'message' => 'Invalid signature'];
        }
        $data = $request->json('data', []);
        $order = Order::where('number', $data['metadata']['order_number'] ?? null)->first();
        if ($order && (int) ($data['amount'] ?? 0) !== $order->total_cents) {
            return ['order' => $order, 'status' => 'ignored', 'ref' => null, 'message' => 'Amount mismatch'];
        }

        return [
            'order' => $order,
            'status' => match ($request->json('event')) {
                'charge.success' => 'paid',
                'charge.failed' => 'failed',
                default => 'pending',
            },
            'ref' => $data['reference'] ?? null,
            'message' => $request->json('event'),
        ];
    }

    public function confirmReturn(Order $order, Request $request): ?string
    {
        $ref = $request->query('reference') ?? $order->gateway_ref;
        if (! $ref) {
            return null;
        }
        $res = Http::withToken($this->config['secret_key'])->get('https://api.paystack.co/transaction/verify/'.urlencode($ref))->json();
        if (($res['data']['status'] ?? null) === 'success' && (int) $res['data']['amount'] === $order->total_cents) {
            return 'paid';
        }

        return null;
    }
}
