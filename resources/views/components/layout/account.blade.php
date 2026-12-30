@props(['title', 'heading' => null, 'eyebrow' => 'My learning', 'actions' => null])
@php
    $tabs = array_filter([
        'my-learning' => 'Dashboard',
        'my-learning.access' => auth()->user()->accessGrants()->exists() ? 'My access' : null,
        'my-learning.certificates' => 'Certificates',
        'my-learning.cpd' => 'CPD record',
        'candidacy.show' => auth()->user()->candidate()->exists() || (\App\Services\Candidacy\CandidacyService::setting('menu_for_everyone', false) && \App\Models\Candidacy\ProgrammeForm::intake()) ? 'My candidacy' : null,
        'candidacy.workspace' => auth()->user()->hasAnyRole(['mentor', 'workplace_supervisor']) ? 'Candidacy workspace' : null,
        'my-learning.notes' => 'Notes',
        'my-learning.saved' => 'Saved',
        'my-learning.achievements' => 'Achievements',
        'my-learning.orders' => 'Orders',
        'company.index' => \App\Models\Company::managedBy(auth()->user())->exists() || auth()->user()->companyMemberships()->whereIn('status', ['invited', 'requested', 'active'])->exists() ? 'My company' : null,
        'team.index' => auth()->user()->ledGroups()->exists() ? 'My team' : null,
        'account.profile' => 'Profile',
    ]);
@endphp
<x-layout.app :title="$title" active="my-account" noindex bodyClass="bg-acpm-surface">
    <div class="container-site pt-12 pb-24 flex flex-col gap-8">
        <div class="flex flex-wrap justify-between items-end gap-4">
            <div class="flex flex-col gap-1">
                <p class="m-0 text-acpm-muted">{{ $eyebrow }}</p>
                <h1 class="m-0 font-heading font-semibold text-[clamp(32px,4vw,44px)] leading-[1.1] tracking-[-.8px]">{{ $heading ?? $title }}</h1>
            </div>
            {{ $actions }}
        </div>
        <nav aria-label="Account" class="flex gap-0 overflow-x-auto border-b border-acpm-line -mt-2">
            @foreach($tabs as $route => $label)
                @php $on = request()->routeIs($route) || ($route === 'team.index' && request()->routeIs('team.*')) || ($route === 'my-learning.orders' && request()->routeIs('my-learning.order')) || ($route === 'candidacy.workspace' && request()->routeIs('candidacy.case')); @endphp
                <a href="{{ route($route) }}" @if($on) aria-current="page" @endif class="px-4 py-3 text-[15px] font-semibold whitespace-nowrap border-b-2 -mb-px no-underline {{ $on ? 'border-acpm-navy text-acpm-ink' : 'border-transparent text-acpm-muted hover:text-acpm-ink' }}">{{ $label }}</a>
            @endforeach
        </nav>
        {{ $slot }}
    </div>
</x-layout.app>
