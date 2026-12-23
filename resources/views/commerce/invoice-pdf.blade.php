@php $b = $order->billing ?? []; @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 44px 48px; }
    body { font-family: DejaVu Sans, sans-serif; color: #12263F; font-size: 10.5px; line-height: 1.5; }
    .top { width: 100%; border-bottom: 3px solid #A29061; padding-bottom: 16px; }
    .top td { vertical-align: top; }
    h1 { font-size: 24px; color: #012D6B; margin: 0; letter-spacing: 1px; }
    .muted { color: #4A5A6E; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 26px; }
    table.items th { background: #012D6B; color: #fff; text-align: left; padding: 8px 10px; font-size: 9px; letter-spacing: .6px; text-transform: uppercase; }
    table.items td { padding: 9px 10px; border-bottom: 1px solid #E3E7ED; }
    .r { text-align: right; }
    .totals { width: 46%; margin-left: 54%; margin-top: 14px; border-collapse: collapse; }
    .totals td { padding: 6px 10px; }
    .totals .grand td { border-top: 2px solid #12263F; font-size: 14px; font-weight: bold; }
    .stamp { display: inline-block; padding: 4px 10px; font-weight: bold; font-size: 11px; letter-spacing: 1px; }
</style></head><body>
<table class="top"><tr>
    <td style="width:55%">@if($logo)<img src="{{ $logo }}" style="height:54px">@endif
        <p style="margin:10px 0 0" class="muted">{{ setting('legal_name', 'Association of Construction Project Managers') }}<br>{{ setting('contact_address', 'Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181') }}<br>VAT no: {{ setting('vat_number', '[ACPM VAT number]') }} · {{ setting('contact_email', 'admin@acpm.co.za') }} · {{ setting('contact_phone', '+27 12 003 2892') }}</p>
    </td>
    <td class="r"><h1>TAX INVOICE</h1>
        <p style="margin:8px 0 0">Invoice no: <b>{{ $order->invoice_number ?? '—' }}</b><br>Order no: {{ $order->number }}<br>Date: {{ ($order->paid_at ?? $order->created_at)->format('j F Y') }}</p>
        <p style="margin:8px 0 0"><span class="stamp" style="background:{{ $order->status === 'paid' ? '#E6F4EC;color:#17663A' : '#FBEAEA;color:#A4262C' }}">{{ strtoupper(\App\Models\Order::STATUSES[$order->status] ?? $order->status) }}</span></p>
    </td>
</tr></table>
<p style="margin-top:22px"><b class="muted" style="font-size:9px;letter-spacing:.6px">BILL TO</b><br>
    <b>{{ trim(($b['first_name'] ?? '').' '.($b['last_name'] ?? '')) ?: $order->user?->name }}</b><br>
    @if(! empty($b['company'])){{ $b['company'] }}<br>@endif
    @if(! empty($b['vat_number']))VAT no: {{ $b['vat_number'] }}<br>@endif
    @if(! empty($b['address'])){!! nl2br(e($b['address'])) !!}<br>@endif
    {{ $b['email'] ?? $order->user?->email }}</p>
<table class="items">
    <thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr></thead>
    <tbody>
        @foreach($order->items as $i)
            <tr><td>{{ $i->name }}</td><td class="r">{{ $i->quantity }}</td><td class="r">{{ money($i->unit_price_cents) }}</td><td class="r">{{ money($i->total_cents) }}</td></tr>
        @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td class="muted">Subtotal</td><td class="r">{{ money($order->subtotal_cents) }}</td></tr>
    @if($order->discount_cents)<tr><td class="muted">Discount{{ $order->coupon ? ' ('.$order->coupon->code.')' : '' }}</td><td class="r">− {{ money($order->discount_cents) }}</td></tr>@endif
    @if($order->vat_cents > 0)
        <tr><td class="muted">Total excl. VAT</td><td class="r">{{ money($order->total_cents - $order->vat_cents) }}</td></tr>
        <tr><td class="muted">VAT @ {{ \App\Support\Vat::percent($order->vat_rate ?? 15) }}</td><td class="r">{{ money($order->vat_cents) }}</td></tr>
    @endif
    <tr class="grand"><td>Total (ZAR)</td><td class="r">{{ money($order->total_cents) }}</td></tr>
</table>
<p class="muted" style="margin-top:36px">Payment method: {{ strtoupper((string) $order->gateway) }}@if($order->gateway_ref) · Ref {{ $order->gateway_ref }}@endif. Thank you for investing in your professional development with the ACPM Training Hub.</p>
</body></html>
