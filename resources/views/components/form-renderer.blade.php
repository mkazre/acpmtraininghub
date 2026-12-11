@props(['form'])
<form method="POST" action="{{ route('forms.submit', $form) }}" class="grid sm:grid-cols-2 gap-x-5 gap-y-5 font-body">
    @csrf
    @if(session('form_success_'.$form->id))
        <div class="sm:col-span-2 alert alert-success">{{ session('form_success_'.$form->id) }}</div>
    @endif
    <div class="hidden" aria-hidden="true"><label>Leave empty<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>
    @foreach($form->fields as $f)
        @php
            $name = $f['name'];
            $id = 'f'.$form->id.'_'.$name;
            $full = ($f['width'] ?? 'full') === 'full' || in_array($f['type'], ['textarea', 'checkbox', 'heading']);
            $opts = collect(preg_split('/\r?\n|,/', (string) ($f['options'] ?? '')))->map(fn ($o) => trim($o))->filter();
        @endphp
        <div class="{{ $full ? 'sm:col-span-2' : '' }}">
            @switch($f['type'])
                @case('heading')
                    <p class="font-heading font-semibold text-[20px] m-0 pt-2">{{ $f['label'] }}</p>
                    @break
                @case('textarea')
                    <label for="{{ $id }}" class="field-label">{{ $f['label'] }} @if(! empty($f['required']))<span class="text-acpm-danger">*</span>@endif</label>
                    <textarea id="{{ $id }}" name="{{ $name }}" class="field" placeholder="{{ $f['placeholder'] ?? '' }}" @required(! empty($f['required']))>{{ old($name) }}</textarea>
                    @break
                @case('select')
                    <label for="{{ $id }}" class="field-label">{{ $f['label'] }} @if(! empty($f['required']))<span class="text-acpm-danger">*</span>@endif</label>
                    <select id="{{ $id }}" name="{{ $name }}" class="field" @required(! empty($f['required']))>
                        <option value="">Choose…</option>
                        @foreach($opts as $o)<option @selected(old($name) === $o)>{{ $o }}</option>@endforeach
                    </select>
                    @break
                @case('radio')
                    <fieldset><legend class="field-label">{{ $f['label'] }}</legend>
                        <div class="flex flex-wrap gap-x-6 gap-y-2">
                            @foreach($opts as $o)<label class="flex items-center gap-2"><input type="radio" name="{{ $name }}" value="{{ $o }}" class="check" @checked(old($name) === $o)> {{ $o }}</label>@endforeach
                        </div>
                    </fieldset>
                    @break
                @case('checkbox')
                    <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="{{ $name }}" value="1" class="check mt-0.5" @checked(old($name)) @required(! empty($f['required']))> <span>{{ $f['label'] }}</span></label>
                    @break
                @default
                    <label for="{{ $id }}" class="field-label">{{ $f['label'] }} @if(! empty($f['required']))<span class="text-acpm-danger">*</span>@endif</label>
                    <input id="{{ $id }}" type="{{ in_array($f['type'], ['email', 'tel', 'number', 'date', 'url']) ? $f['type'] : 'text' }}" name="{{ $name }}" value="{{ old($name, $name === 'email' ? auth()->user()?->email : ($name === 'name' ? auth()->user()?->name : '')) }}" class="field" placeholder="{{ $f['placeholder'] ?? '' }}" @required(! empty($f['required']))>
            @endswitch
            @error($name)<p class="field-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
    <div class="sm:col-span-2 pt-1">
        <button class="btn btn-primary">{{ $form->submit_label }}</button>
    </div>
</form>
