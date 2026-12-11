<?php

namespace App\Services\Payments;

use Illuminate\Support\Collection;

class PaymentManager
{
    public function all(): Collection
    {
        $c = config('services');

        return collect([
            new PayFastGateway($c['payfast'] ?? []),
            new YocoGateway($c['yoco'] ?? []),
            new PaystackGateway($c['paystack'] ?? []),
            new ManualGateway('eft'),
            new ManualGateway('test'),
        ])->keyBy(fn (PaymentGateway $g) => $g->key());
    }

    /** Gateways enabled in Settings and configured with credentials. */
    public function available(): Collection
    {
        $enabled = (array) setting('payment_gateways', ['payfast', 'eft', 'test']);

        return $this->all()->filter(fn (PaymentGateway $g) => in_array($g->key(), $enabled) && $g->isConfigured());
    }

    public function get(string $key): ?PaymentGateway
    {
        return $this->all()->get($key);
    }
}
