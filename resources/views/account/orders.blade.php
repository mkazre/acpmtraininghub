<x-layout.account title="Orders &amp; invoices" heading="Orders & invoices">
    <div class="overflow-x-auto bg-white border border-acpm-line">
        <table class="table-acpm min-w-[680px]">
            <thead><tr><th>Order</th><th>Date</th><th>Items</th><th>Status</th><th class="!text-right">Total</th><th class="!text-right">Invoice</th></tr></thead>
            <tbody>
                @forelse($orders as $o)
                    <tr>
                        <td><a href="{{ route('my-learning.order', $o) }}" class="link-strong">{{ $o->number }}</a></td>
                        <td class="text-acpm-muted whitespace-nowrap">{{ $o->created_at->format('j M Y') }}</td>
                        <td class="text-[14px]">{{ $o->items->pluck('name')->implode(', ') }}</td>
                        <td><x-order-status :status="$o->status" /></td>
                        <td class="text-right font-semibold whitespace-nowrap">{{ money($o->total_cents) }}</td>
                        <td class="text-right">@if(in_array($o->status, ['paid', 'refunded', 'partially_refunded']))<a href="{{ route('orders.invoice', $o) }}" class="link-strong">PDF</a>@elseif($o->status === 'pending')<a href="{{ route('checkout.pay', $o) }}" class="link-strong">Pay now</a>@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-acpm-muted !py-10">You have not placed any orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $orders->links('components.pagination') }}
</x-layout.account>
