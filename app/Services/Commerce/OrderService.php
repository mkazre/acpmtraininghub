<?php

namespace App\Services\Commerce;

use App\Models\AccessGrant;
use App\Models\Cart;
use App\Models\Company;
use App\Models\Enrolment;
use App\Models\Group;
use App\Models\Order;
use App\Models\Product;
use App\Models\Refund;
use App\Models\TokenBatch;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Services\AccessService;
use App\Services\Bunny\LocalCopy;
use App\Services\CompanyService;
use App\Services\EnrolmentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderService
{
    public function __construct(protected CartService $carts, protected EnrolmentService $enrolments) {}

    public function createFromCart(Cart $cart, User $user, array $billing, string $gateway): Order
    {
        return DB::transaction(function () use ($cart, $user, $billing, $gateway) {
            $totals = $this->carts->totals($cart);

            $order = Order::create([
                'user_id' => $user->id,
                'number' => $this->nextNumber(),
                'status' => 'pending',
                'subtotal_cents' => $totals['subtotal'],
                'discount_cents' => $totals['discount'],
                'vat_cents' => $totals['vat'],
                'vat_rate' => $totals['vat_rate'],
                'vat_added_cents' => $totals['vat_added'],
                'total_cents' => $totals['total'],
                'coupon_id' => $totals['coupon']?->id,
                'gateway' => $gateway,
                'billing' => $billing,
            ]);

            foreach ($totals['lines'] as $line) {
                $order->items()->create([
                    'product_id' => $line['item']->product_id,
                    'name' => $line['item']->product->name.($line['item']->quantity > 1 ? ' × '.$line['item']->quantity.($line['item']->product->type === 'tokens' ? '' : ' seats') : ''),
                    'quantity' => $line['item']->quantity,
                    'unit_price_cents' => $line['unit'],
                    'total_cents' => $line['total'],
                ]);
            }

            return $order;
        });
    }

    public function nextNumber(): string
    {
        $next = (int) Order::max('id') + 1001;

        return 'ACPM-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /** Idempotent: safe for ITN/webhook retries. */
    public function markPaid(Order $order, ?string $gatewayRef = null, array $payload = []): Order
    {
        return DB::transaction(function () use ($order, $gatewayRef, $payload) {
            $order = Order::lockForUpdate()->find($order->id);
            if ($order->status === 'paid') {
                return $order;
            }
            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'gateway_ref' => $gatewayRef ?? $order->gateway_ref,
                'gateway_payload' => $payload ?: $order->gateway_payload,
                'invoice_number' => $order->invoice_number ?? $this->nextInvoiceNumber(),
            ]);

            $order->coupon?->increment('used_count');
            $this->fulfil($order);
            $this->generateInvoice($order);

            // Empty the buyer's cart
            Cart::where('user_id', $order->user_id)->each(fn ($c) => $c->items()->delete() && $c->update(['coupon_id' => null]));

            $order->user->notify(new LmsNotification('order_paid', [
                'subject' => 'Payment received: order '.$order->number,
                'heading' => 'Thank you for your payment',
                'lines' => [
                    'We have received '.money($order->total_cents).' for order '.$order->number.'.',
                    'Your tax invoice '.$order->invoice_number.' is attached and available in your account.',
                ],
                'action' => ['Go to my learning', route('my-learning')],
                'attach' => $order->invoice_path ? ['path' => rescue(fn () => LocalCopy::path('local', $order->invoice_path), ''), 'as' => 'Tax invoice '.$order->invoice_number.'.pdf'] : null,
            ]));

            return $order;
        });
    }

    /** Enrol the buyer, or create a company group with N seats for seat products. */
    public function fulfil(Order $order): void
    {
        $user = $order->user;
        foreach ($order->items as $item) {
            $product = $item->product;
            if (! $product || $item->gift_code) {
                continue; // gifts are enrolled when the recipient redeems the code
            }
            if ($product->type === 'tokens') {
                $this->addTokens($order, $product, $item->quantity);

                continue;
            }
            $courses = $product->grantedCourses();

            if ($product->type === 'seats' || $item->quantity > 1) {
                $group = Group::create([
                    'name' => ($order->billing['company'] ?? $user->company ?? $user->name).' – '.$product->name,
                    'company' => $order->billing['company'] ?? $user->company,
                    'seats' => $item->quantity,
                    'notes' => 'Created from order '.$order->number,
                ]);
                $group->leaders()->attach($user->id);
                foreach ($courses as $course) {
                    $group->courses()->attach($course->id, ['seats' => $item->quantity]);
                }
                if (! $user->hasRole('group_leader')) {
                    $user->assignRole('group_leader');
                }
                $item->update(['group_id' => $group->id]);

                continue;
            }

            foreach ($courses as $course) {
                $this->enrolments->enrol($user, $course, 'purchase', ['order_id' => $order->id]);
            }
        }
    }

    /** Token packs go to the buyer's corporate account, which is opened now if they do not have one. */
    protected function addTokens(Order $order, Product $product, int $packs): void
    {
        $user = $order->user;
        $rules = (array) $product->token_rules;
        $company = Company::managedBy($user)->where('status', 'active')->orderByDesc('contact_user_id')->first()
            ?? app(CompanyService::class)->open($user, [
                'name' => ($order->billing['company'] ?? null) ?: $user->company ?: $user->name,
                'vat_number' => $order->billing['vat_number'] ?? null, 'address' => $order->billing['address'] ?? null, 'phone' => $order->billing['phone'] ?? null,
            ], 'order', false);
        $company->batches()->create([
            'order_id' => $order->id,
            'quantity' => max(1, (int) ($rules['tokens'] ?? 1)) * $packs,
            'scope' => $rules['scope'] ?? 'all',
            'course_ids' => $rules['course_ids'] ?? null,
            'category_ids' => $rules['category_ids'] ?? null,
            'include_closed' => (bool) ($rules['include_closed'] ?? true),
            'expires_at' => ! empty($rules['valid_months']) ? now()->addMonths((int) $rules['valid_months'])->endOfDay() : null,
            'note' => $product->name.', order '.$order->number,
        ]);
    }

    public function markFailed(Order $order, string $reason = 'Payment failed', array $payload = []): void
    {
        if ($order->status === 'paid') {
            return;
        }
        $order->update(['status' => 'failed', 'notes' => $reason, 'gateway_payload' => $payload ?: $order->gateway_payload]);
        $order->user?->notify(new LmsNotification('order_failed', [
            'subject' => 'Payment unsuccessful: order '.$order->number,
            'heading' => 'Your payment did not go through',
            'lines' => ['We could not process payment for order '.$order->number.'.', 'Reason: '.$reason, 'Your cart has been kept so you can try again.'],
            'action' => ['Return to checkout', route('checkout')],
        ]));
    }

    public function refund(Order $order, int $amountCents, ?string $reason, bool $revokeAccess, ?User $by = null): Refund
    {
        $refund = $order->refunds()->create([
            'amount_cents' => $amountCents,
            'reason' => $reason,
            'revoke_access' => $revokeAccess,
            'processed_by' => $by?->id,
        ]);
        $refunded = $order->refundedCents();
        $order->update(['status' => $refunded >= $order->total_cents ? 'refunded' : 'partially_refunded']);

        if ($revokeAccess) {
            foreach (TokenBatch::where('order_id', $order->id)->whereNull('voided_at')->get() as $batch) {
                $batch->update(['voided_at' => now()]);
                $batch->grants()->whereNull('revoked_at')->get()->each(fn (AccessGrant $g) => app(AccessService::class)->revoke($g));
            }
            foreach ($order->items as $item) {
                foreach ($item->product?->grantedCourses() ?? [] as $course) {
                    Enrolment::where('user_id', $order->user_id)->where('course_id', $course->id)->where('order_id', $order->id)->delete();
                }
            }
        }

        return $refund;
    }

    public function nextInvoiceNumber(): string
    {
        $count = Order::whereNotNull('invoice_number')->count() + 1;

        return setting('invoice_prefix', 'INV').'-'.now()->format('Y').'-'.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    public function generateInvoice(Order $order): string
    {
        $order->loadMissing(['items', 'user', 'coupon']);
        $logoPath = public_path('images/acpm-training-hub-logo.png');
        $pdf = Pdf::loadView('commerce.invoice-pdf', [
            'order' => $order,
            'logo' => file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null,
        ])->setPaper('a4');
        $path = 'invoices/'.($order->invoice_number ?? $order->number).'.pdf';
        Storage::disk('local')->put($path, $pdf->output());
        $order->forceFill(['invoice_path' => $path])->save();

        return $path;
    }
}
