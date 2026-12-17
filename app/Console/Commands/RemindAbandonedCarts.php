<?php

namespace App\Console\Commands;

use App\Models\Cart;
use App\Models\NotificationLog;
use App\Notifications\LmsNotification;
use App\Support\AlertHooks;
use Illuminate\Console\Command;

/** One reminder for signed-in carts left untouched for N hours (once per cart change). */
class RemindAbandonedCarts extends Command
{
    protected $signature = 'acpm:cart-reminders {--hours=24 : Hours since the cart was last changed}';

    protected $description = 'Remind learners about programmes left in their cart';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $sent = 0;

        Cart::with(['user', 'items.product'])->whereNotNull('user_id')->has('items')
            // Only carts idle between N hours and 7 days, so old carts aren't emailed.
            ->whereBetween('updated_at', [now()->subDays(7), now()->subHours($hours)])
            ->chunkById(200, function ($carts) use (&$sent) {
                foreach ($carts as $cart) {
                    if (! $cart->user) {
                        continue;
                    }
                    $reminded = NotificationLog::where('user_id', $cart->user_id)->where('type', 'cart_reminder')
                        ->where('meta->cart_id', $cart->id)->where('created_at', '>=', $cart->updated_at)->exists();
                    if ($reminded) {
                        continue;
                    }
                    $names = $cart->items->map(fn ($i) => $i->product?->name)->filter()->take(3);
                    $cart->user->notify(new LmsNotification('cart_reminder', [
                        'subject' => 'Your programmes are waiting in your cart',
                        'lines' => array_merge(['You left these in your cart:'], $names->map(fn ($n) => '• '.$n)->all()),
                        'action' => ['Complete your enrolment', route('cart')],
                        'meta' => ['cart_id' => $cart->id],
                    ]));
                    AlertHooks::raise('cart_abandoned', $cart->user->name.' left a cart without paying', [$cart->user->email, $names->implode(', ')], url('/admin/users/'.$cart->user_id.'/edit'));
                    $sent++;
                }
            });

        $this->info("Cart reminders sent: $sent");

        return self::SUCCESS;
    }
}
