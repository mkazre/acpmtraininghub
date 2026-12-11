<x-layout.account title="Privacy & your data" heading="Privacy & your data" eyebrow="My account">
    <div class="grid gap-6" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr))">
        <div class="card p-8 flex flex-col gap-4">
            <h2 class="h-app !text-[22px]">Download your data</h2>
            <p class="m-0 text-acpm-muted">Under the Protection of Personal Information Act (POPIA) you can request a copy of the personal information we hold about you: profile, enrolments, progress, certificates, CPD, orders, quiz results and notes.</p>
            <div><a href="{{ route('account.export') }}" class="btn btn-primary btn-md">Download my data (JSON)</a></div>
        </div>
        <div class="card p-8 flex flex-col gap-4 border-t-[3px] border-t-acpm-danger" x-data="{ open: false }">
            <h2 class="h-app !text-[22px]">Delete your account</h2>
            <p class="m-0 text-acpm-muted">This permanently deletes your account, progress and personal information. Issued certificates stay verifiable for councils and employers, but are no longer linked to an account. This cannot be undone.</p>
            <div><button type="button" class="btn btn-outline btn-md !text-acpm-danger !border-acpm-danger" @click="open=true" x-show="!open">Delete my account…</button></div>
            <form method="POST" action="{{ route('account.destroy') }}" x-show="open" x-cloak class="flex flex-col gap-3">
                @csrf @method('DELETE')
                <label class="field-label !mb-0" for="del-pw">Confirm your password</label>
                <input id="del-pw" type="password" name="password" class="field" required>
                @error('password')<p class="field-error !mt-0">{{ $message }}</p>@enderror
                <label class="field-label !mb-0" for="del-confirm">Type DELETE to confirm</label>
                <input id="del-confirm" name="confirm" class="field" required pattern="DELETE">
                <div class="flex gap-2"><button class="btn btn-md" style="background:#A4262C;color:#fff">Permanently delete</button><button type="button" class="btn btn-outline btn-md" @click="open=false">Cancel</button></div>
            </form>
        </div>
    </div>
</x-layout.account>
