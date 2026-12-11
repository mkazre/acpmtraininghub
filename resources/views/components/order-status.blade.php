@props(['status'])
@php
    $map = ['paid' => 'chip-success', 'pending' => 'chip-warn', 'failed' => 'chip-danger', 'cancelled' => 'chip-muted', 'refunded' => 'chip-muted', 'partially_refunded' => 'chip-muted'];
@endphp
<span class="chip {{ $map[$status] ?? 'chip-muted' }}">{{ \App\Models\Order::STATUSES[$status] ?? ucfirst($status) }}</span>
