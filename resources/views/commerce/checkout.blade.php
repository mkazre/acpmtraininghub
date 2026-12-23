<x-layout.app title="Checkout" noindex>
    <section class="bg-acpm-surface border-b border-acpm-line">
        <div class="container-site pt-12 pb-10 flex flex-col gap-3">
            <x-breadcrumb :items="[['Cart', route('cart')], ['Checkout', null]]" />
            <h1 class="h-page">Checkout</h1>
            <ol class="flex flex-wrap gap-6 text-[14px] font-semibold m-0 p-0 list-none pt-2">
                <li class="text-acpm-success">✓ Cart</li><li class="text-acpm-ink">2 Details &amp; payment</li><li class="text-acpm-muted">3 Start learning</li>
            </ol>
        </div>
    </section>
    <form method="POST" action="{{ route('checkout.place') }}" class="container-site pt-10 pb-24 flex flex-wrap gap-10 items-start" x-data="{ gateway: @js(old('gateway', $gateways->keys()->first())) }">
        @csrf
        <div class="flex-[999_1_560px] min-w-0 flex flex-col gap-8">
            @guest
                <div class="alert alert-info flex flex-wrap justify-between items-center gap-3">
                    <span>Already have an account? Log in for member pricing and faster checkout.</span>
                    <a href="{{ route('login', ['redirect' => route('checkout')]) }}" class="btn btn-primary btn-sm">Log in</a>
                </div>
            @endguest

            <div class="card p-8 grid sm:grid-cols-2 gap-5">
                <h2 class="sm:col-span-2 h-app !text-[22px]">Billing details</h2>
                @foreach([['first_name', 'First name', true], ['last_name', 'Last name', true], ['email', 'Email address', true], ['phone', 'Phone', false], ['company', 'Company (for tax invoice)', false], ['vat_number', 'Company VAT number', false]] as [$f, $label, $req])
                    <div>
                        <label for="{{ $f }}" class="field-label">{{ $label }} @if($req)<span class="text-acpm-danger">*</span>@endif</label>
                        <input id="{{ $f }}" name="{{ $f }}" type="{{ $f === 'email' ? 'email' : 'text' }}" value="{{ old($f, $user?->$f) }}" class="field" @required($req) @if($f === 'email' && $user) readonly @endif>
                        @error($f)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <label for="address" class="field-label">Billing address</label>
                    <textarea id="address" name="address" class="field !min-h-[80px]">{{ old('address') }}</textarea>
                </div>
                @guest
                    <div class="sm:col-span-2 pt-2"><p class="m-0 font-semibold">Create your Training Hub account</p><p class="m-0 text-[14px] text-acpm-muted">You will use this to access your programmes and certificates.</p></div>
                    <div><label for="password" class="field-label">Password <span class="text-acpm-danger">*</span></label><input id="password" type="password" name="password" class="field" required autocomplete="new-password">@error('password')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <div><label for="password_confirmation" class="field-label">Confirm password <span class="text-acpm-danger">*</span></label><input id="password_confirmation" type="password" name="password_confirmation" class="field" required></div>
                @endguest
            </div>

            @if(setting('gifting_enabled', true))
                <div class="card p-8 flex flex-col gap-4" x-data="{ open: {{ old('gift') ? 'true' : 'false' }} }">
                    <label class="flex items-center gap-3 font-semibold cursor-pointer"><input type="checkbox" class="check" x-model="open"> This is a gift for someone else</label>
                    <div x-show="open" x-collapse class="flex flex-col gap-5">
                        @foreach($totals['lines'] as $line)
                            @php $pid = $line['item']->product_id; @endphp
                            @continue($line['item']->quantity > 1 || $line['item']->product->type === 'tokens')
                            <div class="grid sm:grid-cols-2 gap-4 p-4 bg-acpm-surface">
                                <p class="sm:col-span-2 m-0 font-semibold text-[15px]">{{ $line['item']->product->name }}</p>
                                <input name="gift[{{ $pid }}][name]" value="{{ old("gift.$pid.name") }}" placeholder="Recipient name" class="field">
                                <input name="gift[{{ $pid }}][email]" type="email" value="{{ old("gift.$pid.email") }}" placeholder="Recipient email" class="field">
                                <textarea name="gift[{{ $pid }}][message]" class="field sm:col-span-2 !min-h-[70px]" placeholder="Personal message (optional)">{{ old("gift.$pid.message") }}</textarea>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card p-8 flex flex-col gap-4">
                <h2 class="h-app !text-[22px]">Payment method</h2>
                @forelse($gateways as $key => $g)
                    <label class="flex items-center gap-4 p-4 border cursor-pointer" :class="gateway === '{{ $key }}' ? 'border-acpm-navy bg-[#EEF3FA]' : 'border-acpm-line'">
                        <input type="radio" name="gateway" value="{{ $key }}" x-model="gateway" class="check">
                        <span class="flex-1 font-semibold">{{ $g->label() }}</span>
                        @if($key === 'payfast')<span class="text-[12px] text-acpm-muted">Visa · Mastercard · Instant EFT · SnapScan</span>@endif
                    </label>
                @empty
                    <div class="alert alert-warn">Online payment is being configured. Please contact {{ setting('contact_email', 'admin@acpm.co.za') }} to enrol.</div>
                @endforelse
                @error('gateway')<p class="field-error">{{ $message }}</p>@enderror
                <div x-show="gateway === 'eft'" x-cloak class="alert alert-info !text-[14px]">{!! nl2br(e(setting('eft_instructions', 'Your order will be confirmed once payment reflects. Use your order number as the reference. Bank details: [ACPM to supply].'))) !!}</div>
            </div>
        </div>

        <aside class="flex-[1_1_340px] lg:max-w-[400px] card p-8 flex flex-col gap-4 lg:sticky lg:top-6">
            <p class="m-0 font-heading text-[24px] font-semibold">Your order</p>
            @foreach($totals['lines'] as $line)
                <div class="flex justify-between gap-4 text-[15px]"><span>{{ $line['item']->product->name }}@if($line['item']->quantity > 1) <span class="text-acpm-muted">× {{ $line['item']->quantity }}</span>@endif</span><span class="font-semibold whitespace-nowrap">{{ money($line['total']) }}</span></div>
            @endforeach
            <div class="h-px bg-acpm-line"></div>
            @if($totals['discount'])<p class="m-0 flex justify-between text-acpm-success text-[15px]"><span>Discount ({{ $totals['coupon']->code }})</span><span>− {{ money($totals['discount']) }}</span></p>@endif
            @if($totals['vat_label'])<p class="m-0 flex justify-between text-[15px]"><span class="text-acpm-muted">{{ $totals['vat_label'] }}</span><span>{{ money($totals['vat']) }}</span></p>@endif
            <p class="m-0 flex justify-between font-heading text-[26px] font-semibold"><span>Total</span><span>{{ money($totals['total']) }}</span></p>
            <label class="flex items-start gap-3 text-[14px]"><input type="checkbox" name="terms" value="1" class="check mt-0.5" required> <span>I accept the <a href="{{ url('/terms-and-conditions') }}" target="_blank" class="underline">terms</a>, <a href="{{ url('/refund-policy') }}" target="_blank" class="underline">refund policy</a> and <a href="{{ url('/privacy-policy') }}" target="_blank" class="underline">privacy policy</a>.</span></label>
            @error('terms')<p class="field-error !mt-0">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-full" @disabled($gateways->isEmpty())>{{ $totals['total'] === 0 ? 'Complete enrolment' : 'Pay '.money($totals['total']) }}</button>
            <p class="m-0 text-[13px] text-acpm-muted text-center">You will be enrolled automatically as soon as payment is confirmed.</p>
        </aside>
    </form>
</x-layout.app>
