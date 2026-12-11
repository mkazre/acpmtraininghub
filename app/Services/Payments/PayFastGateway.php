<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * PayFast (payfast.io) — redirect + ITN.
 * Docs: https://developers.payfast.co.za/docs#step_1_form_fields
 */
class PayFastGateway implements PaymentGateway
{
    protected const VALID_HOSTS = ['www.payfast.co.za', 'sandbox.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za'];

    public function __construct(protected array $config) {}

    public function key(): string
    {
        return 'payfast';
    }

    public function label(): string
    {
        return 'Card, Instant EFT, SnapScan & more (PayFast)';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['merchant_id']) && ! empty($this->config['merchant_key']);
    }

    protected function host(): string
    {
        return ! empty($this->config['sandbox']) ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
    }

    public function initiate(Order $order): array
    {
        $billing = $order->billing ?? [];
        $fields = [
            'merchant_id' => $this->config['merchant_id'],
            'merchant_key' => $this->config['merchant_key'],
            'return_url' => route('checkout.return', ['order' => $order->number]),
            'cancel_url' => route('checkout.cancel', ['order' => $order->number]),
            'notify_url' => route('payments.notify', 'payfast'),
            'name_first' => $billing['first_name'] ?? $order->user->first_name,
            'name_last' => $billing['last_name'] ?? $order->user->last_name,
            'email_address' => $billing['email'] ?? $order->user->email,
            'm_payment_id' => $order->number,
            'amount' => number_format($order->total_cents / 100, 2, '.', ''),
            'item_name' => 'ACPM Training Hub order '.$order->number,
        ];
        $fields = array_filter($fields, fn ($v) => $v !== null && $v !== '');
        $fields['signature'] = $this->signature($fields, $this->config['passphrase'] ?? null);

        return ['form' => ['action' => $this->host().'/eng/process', 'fields' => $fields]];
    }

    public function signature(array $data, ?string $passphrase): string
    {
        $pairs = [];
        foreach ($data as $k => $v) {
            if ($k === 'signature') {
                continue;
            }
            $pairs[] = $k.'='.urlencode(trim((string) $v));
        }
        $str = implode('&', $pairs);
        if ($passphrase) {
            $str .= '&passphrase='.urlencode(trim($passphrase));
        }

        return md5($str);
    }

    public function handleNotification(Request $request): array
    {
        $data = $request->post();
        $order = Order::where('number', $data['m_payment_id'] ?? null)->first();

        // 1. Signature
        $posted = $data;
        unset($posted['signature']);
        if (($data['signature'] ?? '') !== $this->signature($posted, $this->config['passphrase'] ?? null)) {
            return ['order' => $order, 'status' => 'ignored', 'ref' => null, 'message' => 'Invalid signature'];
        }

        // 2. Source IP belongs to PayFast
        if (empty($this->config['sandbox']) && ! $this->validIp($request->ip())) {
            return ['order' => $order, 'status' => 'ignored', 'ref' => null, 'message' => 'Invalid source IP'];
        }

        // 3. Amount matches
        if (! $order || abs(((float) ($data['amount_gross'] ?? 0)) - $order->total_cents / 100) > 0.01) {
            return ['order' => $order, 'status' => 'ignored', 'ref' => null, 'message' => 'Amount mismatch'];
        }

        // 4. Server confirmation
        $confirm = Http::asForm()->post($this->host().'/eng/query/validate', $posted)->body();
        if (trim($confirm) !== 'VALID') {
            return ['order' => $order, 'status' => 'ignored', 'ref' => null, 'message' => 'Server validation failed'];
        }

        return [
            'order' => $order,
            'status' => match ($data['payment_status'] ?? '') {
                'COMPLETE' => 'paid',
                'FAILED' => 'failed',
                'CANCELLED' => 'failed',
                default => 'pending',
            },
            'ref' => $data['pf_payment_id'] ?? null,
            'message' => $data['payment_status'] ?? null,
        ];
    }

    protected function validIp(?string $ip): bool
    {
        foreach (self::VALID_HOSTS as $host) {
            if (in_array($ip, gethostbynamel($host) ?: [], true)) {
                return true;
            }
        }

        return false;
    }

    public function confirmReturn(Order $order, Request $request): ?string
    {
        return null; // PayFast confirms via ITN only
    }
}
