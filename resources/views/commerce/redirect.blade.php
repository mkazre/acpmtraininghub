<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Redirecting to secure payment…</title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:'Open Sans',system-ui,sans-serif;background:#F5F7FA;color:#12263F}.b{background:#fff;border:1px solid #E3E7ED;border-top:3px solid #012D6B;padding:40px;max-width:420px;text-align:center}.s{width:36px;height:36px;border:3px solid #E3E7ED;border-top-color:#012D6B;border-radius:50%;margin:0 auto 18px;animation:r 1s linear infinite}@keyframes r{to{transform:rotate(360deg)}}button{background:#012D6B;color:#fff;border:0;padding:14px 24px;font-weight:600;cursor:pointer}</style></head>
<body onload="document.forms[0].submit()">
<div class="b"><div class="s"></div><p style="font-size:20px;font-weight:600;margin:0 0 8px">Taking you to secure payment</p><p style="color:#4A5A6E;margin:0 0 20px">Order {{ $order->number }} · {{ money($order->total_cents) }}</p>
<form method="POST" action="{{ $action }}">@foreach($fields as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<noscript><button>Continue to payment</button></noscript></form></div>
</body></html>
