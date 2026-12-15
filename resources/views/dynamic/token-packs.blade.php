@php $packs = \App\Models\Product::where('type', 'tokens')->where('is_active', true)->orderBy('price_cents')->get(); @endphp
@if($packs->isNotEmpty())
    <div class="b-grid cols-3" style="grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr))">
        @foreach($packs as $p)
            @php $n = (int) ($p->token_rules['tokens'] ?? 1); @endphp
            <div class="b-card">
                <p class="b-eyebrow">{{ $n === 1 ? 'Any number' : $n.' tokens' }}</p>
                <h3>{{ $p->name }}</h3>
                <p class="b-h3" style="font-family: var(--font-heading)">{{ $p->price_label }}{{ $n === 1 ? ' per token' : '' }}</p>
                @if($p->description)<p class="b-muted">{{ $p->description }}</p>@endif
                <form method="POST" action="{{ route('cart.add', $p) }}" style="margin-top:auto">@csrf
                    @if($n === 1)<p style="margin:0 0 12px"><label style="display:flex;align-items:center;gap:10px">How many? <input type="number" name="quantity" min="1" max="500" value="1" required style="width:90px;padding:9px 10px;border:1px solid #C9D2DE;font:inherit"></label></p>@endif
                    <button class="b-btn is-navy">Add to cart</button></form>
            </div>
        @endforeach
    </div>
@else
    <div class="b-card">
        <h3>Ask for a price</h3>
        <p class="b-muted">Tell us how many people you want to train and in what. We will send you a quotation and an invoice.</p>
        <div class="b-buttons"><a href="{{ route('register', ['type' => 'corporate']) }}" class="b-btn is-navy">Open a corporate account</a><a href="{{ route('contact') }}" class="b-btn is-outline">Contact us</a></div>
    </div>
@endif
