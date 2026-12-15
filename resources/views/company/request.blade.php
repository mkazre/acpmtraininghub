<x-layout.app title="Approve a colleague" noindex>
    <section class="container-site py-20"><div class="card max-w-[680px] mx-auto p-10 flex flex-col gap-6">
        <p class="eyebrow">{{ $member->company->name }}</p>
        @if($member->status === 'requested')
            <h1 class="h-page !text-[34px]">Does this person work for your company?</h1>
            <dl class="m-0 border border-acpm-line divide-y divide-acpm-line">
                <div class="flex flex-wrap gap-x-4 px-4 py-3"><dt class="w-[90px] text-acpm-muted">Name</dt><dd class="m-0 font-semibold">{{ $member->display_name }}</dd></div>
                <div class="flex flex-wrap gap-x-4 px-4 py-3"><dt class="w-[90px] text-acpm-muted">Email</dt><dd class="m-0 font-semibold break-all">{{ $member->email }}</dd></div>
            </dl>
            <p class="m-0 text-acpm-muted">If you approve, you can give this person tokens from your corporate account. Nothing is spent until you do.</p>
            <form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-wrap gap-3">@csrf
                <button name="answer" value="approve" class="btn btn-primary">Yes, approve</button>
                <button name="answer" value="decline" class="btn btn-outline">No, decline</button>
            </form>
        @else
            <h1 class="h-page !text-[34px]">{{ $member->status === 'active' ? 'Approved' : 'Not approved' }}</h1>
            <p class="m-0">{{ $member->display_name }} {{ $member->status === 'active' ? 'is part of' : 'is not linked to' }} the corporate account of {{ $member->company->name }}. Nothing more to do.</p>
            <div><a href="{{ route('company.index') }}" class="btn btn-primary">Open your corporate account</a></div>
        @endif
    </div></section>
</x-layout.app>
