@php
    $messages = collect([
        'success' => session('success'),
        'error' => session('error'),
        'info' => session('status') ?? session('info'),
        'warn' => session('warning'),
    ])->filter();
@endphp
<div aria-live="polite" class="fixed z-[60] top-4 right-4 left-4 sm:left-auto sm:w-[420px] flex flex-col gap-3 pointer-events-none"
     x-data="{ toasts: [] }"
     @toast.window="toasts.push({ id: Date.now(), type: $event.detail.type || 'success', text: $event.detail.text }); setTimeout(() => toasts.shift(), 5000)">
    @foreach($messages as $type => $text)
        <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 7000)" x-show="show" x-transition.opacity
             class="pointer-events-auto alert alert-{{ $type }} shadow-[0_18px_40px_rgba(18,38,63,.16)] flex gap-3 items-start bg-white">
            <span class="flex-1">{{ $text }}</span>
            <button type="button" @click="show=false" aria-label="Dismiss" class="opacity-60 hover:opacity-100">✕</button>
        </div>
    @endforeach
    <template x-for="t in toasts" :key="t.id">
        <div class="pointer-events-auto alert shadow-[0_18px_40px_rgba(18,38,63,.16)]" :class="'alert-' + t.type" x-text="t.text"></div>
    </template>
</div>
