<x-layout.app title="Your cart" noindex>
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-12 pb-10 flex flex-col gap-3">
            <x-breadcrumb :items="[['Cart', null]]" />
            <h1 class="h-page">Your cart</h1>
        </div>
    </section>
    <section class="container-site pt-10 pb-24">
        @if(! $cart || $cart->items->isEmpty())
            <div class="card p-12 text-center max-w-[640px] mx-auto">
                <p class="m-0 font-heading text-[26px] font-semibold">Your cart is empty</p>
                <p class="text-acpm-muted mt-2 mb-6">Browse competency-aligned CPD programmes for built-environment professionals.</p>
                <a href="{{ route('catalogue') }}" class="btn btn-primary">Browse programmes</a>
            </div>
        @else
            <div class="flex flex-wrap gap-10 items-start">
                <div class="flex-[999_1_560px] min-w-0 flex flex-col gap-4">
                    @foreach($totals['lines'] as $line)
                        @php $item = $line['item']; $p = $item->product; $course = $p->course; @endphp
                        <div class="card p-5 flex flex-wrap gap-5 items-center">
                            <div class="w-[120px] h-[80px] shrink-0 bg-acpm-navy relative overflow-hidden" style="background-image: radial-gradient(circle at 85% 20%, rgba(255,255,255,.18) 0 30px, transparent 31px)">
                                @if($course?->featured_image)<img src="{{ media_url($course->featured_image) }}" alt="" class="absolute inset-0 w-full h-full object-cover">@endif
                            </div>
                            <div class="flex-1 min-w-[200px] flex flex-col gap-1">
                                <p class="m-0 font-semibold text-[17px]">{{ $p->name }}</p>
                                <p class="m-0 text-[14px] text-acpm-muted">
                                    {{ \App\Models\Product::TYPES[$p->type] ?? '' }}@if($course && $course->cpd_credits > 0) · {{ $course->cpd_label }}@endif
                                    @if($p->type === 'tokens') · <strong class="text-acpm-ink">{{ ($p->token_rules['tokens'] ?? 1) * $item->quantity }} tokens for your corporate account</strong>@elseif($item->quantity > 1) · <strong class="text-acpm-ink">Team purchase: you will receive {{ $item->quantity }} seats to assign</strong>@endif
                                </p>
                                <div class="flex flex-wrap items-center gap-4 pt-1 text-[14px]">
                                    <form method="POST" action="{{ route('cart.update', $item) }}" class="flex items-center gap-2">@csrf @method('PATCH')
                                        <label for="q{{ $item->id }}" class="text-acpm-muted">{{ $p->type === 'tokens' ? (($p->token_rules['tokens'] ?? 1) > 1 ? 'Packs' : 'Tokens') : 'Seats' }}</label>
                                        <input id="q{{ $item->id }}" type="number" name="quantity" min="1" max="500" value="{{ $item->quantity }}" class="field !min-h-[38px] !w-[80px] !py-1 !px-2" onchange="this.form.submit()">
                                    </form>
                                    <form method="POST" action="{{ route('cart.remove', $item) }}">@csrf @method('DELETE')<button class="font-semibold text-acpm-muted hover:text-acpm-danger">Remove</button></form>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="m-0 font-heading text-[22px] font-semibold">{{ money($line['total']) }}</p>
                                @if($item->quantity > 1)<p class="m-0 text-[13px] text-acpm-muted">{{ money($line['unit']) }} each</p>@endif
                                @if($p->member_price_cents !== null && ! auth()->user()?->is_member)<p class="m-0 text-[13px] text-acpm-muted">Members pay {{ money($p->member_price_cents) }}</p>@endif
                            </div>
                        </div>
                    @endforeach
                    <a href="{{ route('catalogue') }}" class="link-strong text-[15px]">← Continue browsing</a>
                </div>

                <aside class="flex-[1_1_340px] lg:max-w-[400px] card p-8 flex flex-col gap-4 lg:sticky lg:top-6">
                    <p class="m-0 font-heading text-[24px] font-semibold">Order summary</p>
                    <div class="flex flex-col gap-2.5 text-[15px]">
                        <p class="m-0 flex justify-between"><span class="text-acpm-muted">Subtotal</span><span>{{ money($totals['subtotal']) }}</span></p>
                        @if($totals['discount'])
                            <p class="m-0 flex justify-between text-acpm-success"><span>Coupon {{ $totals['coupon']->code }} <form method="POST" action="{{ route('cart.coupon.remove') }}" class="inline">@csrf @method('DELETE')<button class="text-[12px] underline text-acpm-muted ml-1">remove</button></form></span><span>− {{ money($totals['discount']) }}</span></p>
                        @endif
                        @if($totals['vat_label'])<p class="m-0 flex justify-between"><span class="text-acpm-muted">{{ $totals['vat_label'] }}</span><span>{{ money($totals['vat']) }}</span></p>@endif
                    </div>
                    <div class="h-px bg-acpm-line"></div>
                    <p class="m-0 flex justify-between font-heading text-[26px] font-semibold"><span>Total</span><span>{{ money($totals['total']) }}</span></p>
                    <form method="POST" action="{{ route('cart.coupon') }}" class="flex gap-2">@csrf
                        <label for="coupon" class="sr-only">Coupon code</label>
                        <input id="coupon" name="code" placeholder="Coupon code" class="field !min-h-[46px] uppercase">
                        <button class="btn btn-outline btn-sm">Apply</button>
                    </form>
                    <a href="{{ route('checkout') }}" class="btn btn-primary w-full">Proceed to checkout</a>
                    <p class="m-0 text-[13px] text-acpm-muted text-center flex items-center justify-center gap-2"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="9" width="12" height="8.5"/><path d="M6.5 9V6.5a3.5 3.5 0 0 1 7 0V9"/></svg>Secure payment · ZAR · Tax invoice included</p>
                </aside>
            </div>
        @endif
    </section>
</x-layout.app>
