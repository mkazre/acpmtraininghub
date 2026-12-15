{{-- Shown after submitting when companies with a similar name exist --}}
@if($similar = session('similar'))
    <div class="sm:col-span-2 alert alert-warn flex flex-col gap-3" role="alert">
        <p class="m-0 font-semibold">Is your company already here?</p>
        <p class="m-0 text-acpm-ink text-[15px]">We found companies with a similar name. If yours is one of them, choose it and we will ask its main contact to approve you. Then submit the form again.</p>
        @foreach($similar as $c)
            <label class="flex items-center gap-3 text-acpm-ink"><input type="radio" name="company_choice" value="{{ $c['id'] }}" class="check" required> <span class="font-semibold">{{ $c['name'] }}</span></label>
        @endforeach
        <label class="flex items-center gap-3 text-acpm-ink"><input type="radio" name="company_choice" value="new" class="check" required> None of these. Open a new account</label>
    </div>
@endif
