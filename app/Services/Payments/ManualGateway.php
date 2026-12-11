<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * "eft" = pay by bank transfer, admin marks the order paid.
 * "test" = local/staging sandbox that marks the order paid immediately (never enabled in production).
 */
class ManualGateway implements PaymentGateway
{
    public function __construct(protected string $mode = 'eft') {}

    public function key(): string
    {
        return $this->mode;
    }

    public function label(): string
    {
        return $this->mode === 'test' ? 'Test payment (sandbox – no money moves)' : 'Direct EFT / bank transfer';
    }

    public function isConfigured(): bool
    {
        return $this->mode === 'test' ? ! app()->isProduction() : (bool) setting('eft_enabled', true);
    }

    public function initiate(Order $order): array
    {
        if ($this->mode === 'test') {
            return ['redirect' => route('checkout.return', ['order' => $order->number, 'test_pay' => 1])];
        }

        return ['redirect' => route('checkout.return', ['order' => $order->number])];
    }

    public function handleNotification(Request $request): array
    {
        return ['order' => null, 'status' => 'ignored', 'ref' => null, 'message' => 'Not supported'];
    }

    public function confirmReturn(Order $order, Request $request): ?string
    {
        return $this->mode === 'test' && $request->boolean('test_pay') && ! app()->isProduction() ? 'paid' : null;
    }
}
