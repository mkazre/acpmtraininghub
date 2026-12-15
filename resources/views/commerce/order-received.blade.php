<x-layout.app title="Order received" noindex>
    <section class="container-site py-16">
        <div class="max-w-[760px] mx-auto flex flex-col gap-8">
            <div class="text-center flex flex-col items-center gap-4">
                @if($order->status === 'paid')
                    <span class="w-20 h-20 rounded-full bg-acpm-success-tint text-acpm-success flex items-center justify-center"><svg width="40" height="40" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 10.5 8 14.5 16 5.5"/></svg></span>
                    <h1 class="h-page">{{ $order->items->every(fn ($i) => $i->product?->type === 'tokens') ? 'Thank you, your tokens are ready!' : "Thank you, you're enrolled!" }}</h1>
                    <p class="m-0 text-acpm-muted text-[18px]">Payment received for order <strong class="text-acpm-ink">{{ $order->number }}</strong>. A tax invoice has been emailed to {{ $order->billing['email'] ?? $order->user->email }}.</p>
                @elseif($order->status === 'pending')
                    <span class="w-20 h-20 rounded-full bg-acpm-warn-tint text-[#7A5A00] flex items-center justify-center text-[34px]">⏳</span>
                    <h1 class="h-page">Order received</h1>
                    <p class="m-0 text-acpm-muted text-[18px]">
                        @if($order->gateway === 'eft')We will enrol you as soon as your EFT payment reflects. Please use <strong class="text-acpm-ink">{{ $order->number }}</strong> as your reference.
                        @else We are waiting for confirmation from the payment provider. This usually takes a few seconds, refresh this page shortly.@endif
                    </p>
                    @if($order->gateway === 'eft')<div class="alert alert-info text-left w-full">{!! nl2br(e(setting('eft_instructions', 'Bank details: [ACPM to supply].'))) !!}</div>@endif
                @else
                    <h1 class="h-page">Payment not completed</h1>
                    <p class="m-0 text-acpm-muted">Your order {{ $order->number }} is {{ strtolower(\App\Models\Order::STATUSES[$order->status] ?? $order->status) }}.</p>
                    <a href="{{ route('checkout') }}" class="btn btn-primary">Try again</a>
                @endif
            </div>
            <div class="card">
                @foreach($order->items as $item)
                    <div class="flex flex-wrap justify-between items-center gap-4 p-6 border-b border-acpm-line last:border-0">
                        <div>
                            <p class="m-0 font-semibold">{{ $item->name }}</p>
                            @if($item->gift_recipient_email)<p class="m-0 text-[14px] text-acpm-muted">Gift sent to {{ $item->gift_recipient_email }}</p>@endif
                            @if($item->group)<p class="m-0 text-[14px] text-acpm-muted">{{ $item->quantity }} seats ready to assign</p>@endif
                        </div>
                        @if($order->status === 'paid')
                            @if($item->product?->type === 'tokens')<a href="{{ route('company.index') }}" class="btn btn-primary btn-sm">Give out tokens</a>
                            @elseif($item->group)<a href="{{ route('team.show', $item->group) }}" class="btn btn-primary btn-sm">Assign seats</a>
                            @elseif(! $item->gift_code && $item->product?->course)<a href="{{ route('courses.resume', $item->product->course) }}" class="btn btn-primary btn-sm">Start learning</a>@endif
                        @endif
                    </div>
                @endforeach
                <div class="p-6 bg-acpm-surface flex justify-between font-heading text-[22px] font-semibold"><span>Total paid</span><span>{{ money($order->total_cents) }}</span></div>
            </div>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="{{ route('my-learning') }}" class="btn btn-primary">Go to My learning</a>
                @if($order->status === 'paid')<a href="{{ route('orders.invoice', $order) }}" class="btn btn-outline">Download tax invoice</a>@endif
            </div>
        </div>
    </section>
</x-layout.app>
