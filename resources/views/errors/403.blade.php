<x-layout.app title="Access denied" noindex>
    <section class="container-site py-24 max-w-[760px] flex flex-col gap-5">
        <p class="eyebrow">ERROR 403</p>
        <h1 class="h-page">You don't have access to this page</h1>
        <p class="m-0 text-acpm-muted text-[18px]">{{ $exception->getMessage() && $exception->getMessage() !== 'Forbidden' ? $exception->getMessage() : 'If you think this is a mistake, contact the ACPM office.' }}</p>
        <div class="flex gap-3"><a href="{{ url()->previous() }}" class="btn btn-outline">Go back</a><a href="{{ route('home') }}" class="btn btn-primary">Home</a></div>
    </section>
</x-layout.app>
