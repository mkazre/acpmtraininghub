<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /**
     * Start a payment. Returns either ['redirect' => url] or ['form' => ['action' => url, 'fields' => [...]]].
     */
    public function initiate(Order $order): array;

    /**
     * Verify an asynchronous notification (ITN / webhook).
     * Returns ['order' => ?Order, 'status' => paid|failed|pending|ignored, 'ref' => ?string, 'message' => ?string].
     */
    public function handleNotification(Request $request): array;

    /** Optional synchronous confirmation on the return URL (e.g. Paystack verify). */
    public function confirmReturn(Order $order, Request $request): ?string;
}
