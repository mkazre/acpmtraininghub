<x-layout.account :title="'Order '.$order->number" :heading="'Order '.$order->number" eyebrow="Orders & invoices">
    <x-slot:actions>
        @if(in_array($order->status, ['paid', 'refunded', 'partially_refunded']))<a href="{{ route('orders.invoice', $order) }}" class="btn btn-primary btn-md">Download tax invoice</a>@endif
        @if($order->status === 'pending')<a href="{{ route('checkout.pay', $order) }}" class="btn btn-primary btn-md">Complete payment</a>@endif
    </x-slot:actions>
    <div class="flex flex-wrap gap-8 items-start">
        <div class="flex-[999_1_560px] bg-white border border-acpm-line">
            <table class="table-acpm">
                <thead><tr><th>Item</th><th class="!text-right">Qty</th><th class="!text-right">Total</th></tr></thead>
                <tbody>
                    @foreach($order->items as $i)
                        <tr>
                            <td><span class="font-semibold">{{ $i->name }}</span>
                                @if($i->group)<br><a href="{{ route('team.show', $i->group) }}" class="text-[14px]">Manage {{ $i->quantity }} seats →</a>@endif
                                @if($i->gift_recipient_email)<br><span class="text-[14px] text-acpm-muted">Gift for {{ $i->gift_recipient_name ?? $i->gift_recipient_email }} · {{ $i->gift_redeemed_at ? 'Redeemed' : 'Not yet redeemed' }}</span>@endif
                            </td>
                            <td class="text-right">{{ $i->quantity }}</td>
                            <td class="text-right">{{ money($i->total_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex-[1_1_300px] lg:max-w-[360px] card p-6 flex flex-col gap-3 text-[15px]">
            <p class="m-0 flex justify-between"><span class="text-acpm-muted">Status</span><x-order-status :status="$order->status" /></p>
            <p class="m-0 flex justify-between"><span class="text-acpm-muted">Date</span><span>{{ $order->created_at->format('j M Y H:i') }}</span></p>
            <p class="m-0 flex justify-between"><span class="text-acpm-muted">Payment</span><span>{{ $order->gateway ? strtoupper($order->gateway) : '—' }}</span></p>
            <div class="h-px bg-acpm-line"></div>
            <p class="m-0 flex justify-between"><span class="text-acpm-muted">Subtotal</span><span>{{ money($order->subtotal_cents) }}</span></p>
            @if($order->discount_cents)<p class="m-0 flex justify-between"><span class="text-acpm-muted">Discount</span><span>− {{ money($order->discount_cents) }}</span></p>@endif
            @if($order->vatLabel())<p class="m-0 flex justify-between"><span class="text-acpm-muted">{{ $order->vatLabel() }}</span><span>{{ money($order->vat_cents) }}</span></p>@endif
            <p class="m-0 flex justify-between font-heading text-[22px] font-semibold"><span>Total</span><span>{{ money($order->total_cents) }}</span></p>
            @if($order->status === 'pending' && $order->gateway === 'eft')
                <div class="alert alert-info !text-[14px]">{!! nl2br(e(setting('eft_instructions', 'Please use your order number as the payment reference. Bank details: [ACPM to supply].'))) !!}</div>
            @endif
        </div>
    </div>
</x-layout.account>
