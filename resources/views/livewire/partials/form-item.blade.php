@php
    // $item: the field as built in the admin panel; $model: where its answer lives; $row: the group row it is in, if any
    $type = $item['type'] ?? 'text';
    $id = 'fw_'.str_replace('.', '_', $model);
    $full = ($item['width'] ?? 'full') === 'full' || in_array($type, ['textarea', 'checkbox', 'checkboxes', 'heading', 'paragraph', 'group', 'password', 'file', 'daterange', 'sessions']);
    $required = ! empty($item['required']);
    $options = \App\Support\FormEngine::options($item, $answers, $row);
    // answers that other fields depend on update the form at once; typing does not
    $live = in_array($type, ['select', 'radio', 'checkbox', 'checkboxes', 'company']) ? 'wire:model.live' : 'wire:model.blur';
    $errorKey = $model;
    $path = \Illuminate\Support\Str::after($model, 'answers.');
    $approxModel = $row !== null ? \Illuminate\Support\Str::beforeLast($model, '.').'.'.($item['name'] ?? '').'_approx' : 'answers.'.($item['name'] ?? '').'_approx';
@endphp
<div class="{{ $full ? 'sm:col-span-2' : '' }}" wire:key="{{ $id }}">
    @switch($type)
        @case('heading')
            <p class="font-heading font-semibold text-[20px] m-0 pt-2">{{ $item['label'] ?? '' }}</p>
            @if(! empty($item['help']))<p class="m-0 mt-1 text-acpm-muted text-[15px]">{{ $item['help'] }}</p>@endif
            @break
        @case('paragraph')
            <div class="border border-acpm-line bg-acpm-surface p-5 text-[15px] leading-relaxed">
                @if(! empty($item['label']))<p class="m-0 mb-2 font-semibold">{{ $item['label'] }}</p>@endif
                <div class="text-acpm-muted">{!! nl2br(e($item['help'] ?? '')) !!}</div>
            </div>
            @break
        @case('group')
            <fieldset class="flex flex-col gap-4">
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                @if(! empty($item['help']))<p class="m-0 text-acpm-muted text-[14px]">{{ $item['help'] }}</p>@endif
                @foreach(array_values((array) ($value ?? [])) as $i => $groupRow)
                    <div class="border border-acpm-line p-5 grid sm:grid-cols-2 gap-x-5 gap-y-4" wire:key="{{ $id }}_{{ $i }}">
                        <div class="sm:col-span-2 flex justify-between items-center">
                            <p class="m-0 font-semibold text-[15px]">{{ $item['row_label'] ?? $item['label'] ?? 'Item' }} {{ $i + 1 }}</p>
                            <button type="button" wire:click="removeRow('{{ $item['name'] }}', {{ $i }})" class="text-[14px] underline text-acpm-muted">Remove</button>
                        </div>
                        @foreach((array) ($item['fields'] ?? []) as $sub)
                            @if(\App\Support\FormEngine::visible($sub, $answers, (array) $groupRow))
                                @include('livewire.partials.form-item', ['item' => $sub, 'model' => $model.'.'.$i.'.'.($sub['name'] ?? ''), 'value' => $groupRow[$sub['name'] ?? ''] ?? null, 'row' => (array) $groupRow])
                            @endif
                        @endforeach
                    </div>
                @endforeach
                @if(count((array) ($value ?? [])) < max(1, (int) ($item['max_rows'] ?? 10)))
                    <div><button type="button" wire:click="addRow('{{ $item['name'] }}')" class="btn btn-outline btn-sm">+ {{ $item['add_label'] ?? 'Add another' }}</button></div>
                @endif
            </fieldset>
            @break
        @case('textarea')
            <label for="{{ $id }}" class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</label>
            <textarea id="{{ $id }}" {{ $live }}="{{ $model }}" class="field" rows="4" placeholder="{{ $item['placeholder'] ?? '' }}"></textarea>
            @break
        @case('select')
        @case('company')
            @php if ($type === 'company') { $options = [...array_values($companies), $item['other_label'] ?? 'My company is not listed']; } @endphp
            <label for="{{ $id }}" class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</label>
            <select id="{{ $id }}" {{ $live }}="{{ $model }}" class="field">
                <option value="">{{ $item['placeholder'] ?? 'Please select' }}</option>
                @foreach($options as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
            </select>
            @break
        @case('radio')
            <fieldset>
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                <div class="flex flex-col gap-2.5 mt-1">
                    @foreach($options as $k => $o)<label class="flex items-start gap-3 text-[15px]"><input type="radio" {{ $live }}="{{ $model }}" value="{{ $o }}" class="check mt-0.5"> <span>{{ $o }}</span></label>@endforeach
                </div>
            </fieldset>
            @break
        @case('checkboxes')
            <fieldset>
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                <div class="flex flex-col gap-2.5 mt-1">
                    @foreach($options as $o)<label class="flex items-start gap-3 text-[15px]"><input type="checkbox" {{ $live }}="{{ $model }}" value="{{ $o }}" class="check mt-0.5"> <span>{{ $o }}</span></label>@endforeach
                </div>
            </fieldset>
            @break
        @case('sessions')
            @php
                $sessionChoices = app(\App\Services\ProgrammeSessions::class)->choices($item);
                $picked = (array) data_get($answers, $path, []);
                $most = (int) ($item['max'] ?? 0);
            @endphp
            <fieldset>
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                <p class="m-0 mb-3 text-acpm-muted text-[14px]">First come, first served.@if($most) Choose up to {{ $most }}. You have chosen {{ count($picked) }}.@endif</p>
                @if(! $sessionChoices)
                    <p class="m-0 text-[15px]">There are no open sessions at the moment. Please contact ACPM.</p>
                @endif
                <div class="flex flex-col gap-2">
                    @foreach($sessionChoices as $label => $c)
                        @php $isPicked = in_array($label, $picked, true); $full = $most && count($picked) >= $most && ! $isPicked; @endphp
                        <label class="flex items-start gap-3 border p-3 text-[15px] {{ $c['open'] ? 'border-acpm-line bg-white cursor-pointer' : 'border-acpm-line bg-acpm-surface opacity-70' }} {{ $isPicked ? 'border-acpm-navy' : '' }}">
                            <input type="checkbox" wire:model.live="{{ $model }}" value="{{ $label }}" class="check mt-1" @disabled(! $c['open'] || $full)>
                            <span class="flex-1 min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <strong>{{ $c['date'] ?? 'No date yet' }}</strong>
                                    <span class="chip {{ match ($c['state']) { 'Open' => 'chip-success', 'Taken' => 'chip-muted', 'Reserve topic' => 'chip-muted', default => 'chip-warn' } }}">{{ $c['state'] }}</span>
                                    @if($c['area'])<span class="text-acpm-muted text-[13px]">{{ $c['area'] }}</span>@endif
                                </span>
                                @foreach($c['topics'] as $n => $topic)
                                    <span class="block mt-1"><span class="text-acpm-muted text-[13px]">{{ count($c['topics']) > 1 ? ($n === 0 ? 'First hour' : 'Second hour').': ' : '' }}</span>{{ $topic }}</span>
                                @endforeach
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @foreach(array_keys($picked) as $n)
                @error($errorKey.'.'.$n)<p class="field-error">{{ $message }}</p>@enderror
            @endforeach
            @break
        @case('checkbox')
            <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" {{ $live }}="{{ $model }}" value="1" class="check mt-0.5"> <span>{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</span></label>
            @break
        @case('password')
            <div class="grid sm:grid-cols-2 gap-5">
                <div>
                    <label for="{{ $id }}" class="field-label">{{ $item['label'] ?? 'Create password' }} <span class="text-acpm-danger">*</span></label>
                    <input id="{{ $id }}" type="password" wire:model.blur="{{ $model }}" class="field" autocomplete="new-password">
                </div>
                <div>
                    <label for="{{ $id }}_c" class="field-label">Confirm password <span class="text-acpm-danger">*</span></label>
                    <input id="{{ $id }}_c" type="password" wire:model.blur="{{ $model }}_confirmation" class="field" autocomplete="new-password">
                </div>
            </div>
            <p class="m-0 mt-2 text-acpm-muted text-[14px]">At least 8 characters, with letters and numbers. Already have an account? <a href="{{ route('login', ['redirect' => url()->current()]) }}" class="underline">Log in</a>.</p>
            @break
        @case('file')
            @php
                $slot = str_replace('.', '__', $path);
                $types = \App\Support\FormEngine::fileTypes($item);
                $max = \App\Support\FormEngine::maxFiles($item);
                $chosen = array_values(array_filter((array) ($value ?? []), 'is_string'));
            @endphp
            <fieldset>
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                @if($chosen)
                    <ul class="list-none m-0 mb-3 p-0 flex flex-col gap-2">
                        @foreach($chosen as $fileId)
                            <li class="flex items-center justify-between gap-3 border border-acpm-line bg-acpm-surface px-4 py-2.5 text-[15px]" wire:key="{{ $id }}_f_{{ $fileId }}">
                                <span class="flex items-center gap-2 min-w-0"><svg class="w-4 h-4 shrink-0 text-acpm-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg><span class="truncate">{{ $files[$fileId]['name'] ?? 'File' }}</span>
                                    @if(! empty($files[$fileId]['size']))<span class="text-acpm-muted text-[13px] whitespace-nowrap">{{ number_format($files[$fileId]['size'] / 1048576, 1) }} MB</span>@endif</span>
                                <button type="button" wire:click="removeFile('{{ $path }}', '{{ $fileId }}')" class="text-[14px] underline text-acpm-muted">Remove</button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if(count($chosen) < $max)
                    <label for="{{ $id }}" class="flex flex-col items-center justify-center gap-1 border border-dashed border-acpm-line bg-white px-5 py-6 text-center cursor-pointer hover:border-acpm-navy"
                           x-data="{ busy: false, progress: 0 }" x-on:livewire-upload-start="busy = true" x-on:livewire-upload-finish="busy = false" x-on:livewire-upload-error="busy = false" x-on:livewire-upload-progress="progress = $event.detail.progress">
                        <span class="font-semibold text-[15px]" x-show="! busy">{{ $item['button_label'] ?? ($max > 1 ? 'Choose files' : 'Choose a file') }}</span>
                        <span class="font-semibold text-[15px]" x-show="busy" x-cloak>Uploading… <span x-text="progress + '%'"></span></span>
                        <span class="text-acpm-muted text-[13px]">{{ strtoupper(implode(', ', $types)) }} · up to {{ \App\Support\FormEngine::maxMegabytes($item) }} MB each @if($max > 1)· up to {{ $max }} files @endif</span>
                        <input id="{{ $id }}" type="file" class="sr-only" wire:model="uploads.{{ $slot }}" accept="{{ implode(',', array_map(fn ($t) => '.'.$t, $types)) }}" @if($max > 1) multiple @endif>
                    </label>
                @endif
            </fieldset>
            @break
        @case('daterange')
            @php $range = is_array($value) ? $value : []; @endphp
            <fieldset>
                <legend class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</legend>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label for="{{ $id }}_from" class="text-[14px] text-acpm-muted">{{ $item['from_label'] ?? 'From' }}</label>
                        <input id="{{ $id }}_from" type="date" wire:model.blur="{{ $model }}.from" class="field">
                        @error($model.'.from')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="{{ $id }}_to" class="text-[14px] text-acpm-muted">{{ $item['to_label'] ?? 'To' }}</label>
                        <input id="{{ $id }}_to" type="date" wire:model.blur="{{ $model }}.to" class="field" @disabled(! empty($range['present']))>
                        @error($model.'.to')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex flex-wrap gap-x-6 gap-y-2 mt-2.5">
                    @if(! empty($item['allow_present']))
                        <label class="flex items-center gap-2 text-[14px]"><input type="checkbox" wire:model.live="{{ $model }}.present" value="1" class="check"> {{ $item['present_label'] ?? 'Still ongoing (to the present)' }}</label>
                    @endif
                    @if(! empty($item['approx']))
                        <label class="flex items-center gap-2 text-[14px]"><input type="checkbox" wire:model.live="{{ $approxModel }}" value="1" class="check"> These dates are approximate</label>
                    @endif
                </div>
            </fieldset>
            @break
        @case('duration')
            @php $worked = \App\Support\FormEngine::duration($item, $answers, $row); @endphp
            <p class="field-label">{{ $item['label'] ?? '' }}</p>
            <p class="m-0 border border-acpm-line bg-acpm-surface px-4 py-3 text-[15px] {{ $worked ? '' : 'text-acpm-muted' }}">{{ $worked ?? ($item['placeholder'] ?? 'Worked out from your dates') }}</p>
            @break
        @case('date')
            <label for="{{ $id }}" class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</label>
            <input id="{{ $id }}" type="date" wire:model.live.debounce.500ms="{{ $model }}" class="field">
            @if(! empty($item['approx']))
                <label class="flex items-center gap-2 text-[14px] mt-2"><input type="checkbox" wire:model.live="{{ $approxModel }}" value="1" class="check"> This date is approximate</label>
            @endif
            @break
        @default
            <label for="{{ $id }}" class="field-label">{{ $item['label'] ?? '' }} @if($required)<span class="text-acpm-danger">*</span>@endif</label>
            <input id="{{ $id }}" type="{{ in_array($type, ['email', 'tel', 'number', 'url']) ? $type : 'text' }}" {{ $live }}="{{ $model }}" class="field" placeholder="{{ $item['placeholder'] ?? '' }}" @if($type === 'email' && ($item['save_to'] ?? '') === 'email' && auth()->check()) readonly @endif>
    @endswitch
    @if(! in_array($type, ['heading', 'paragraph', 'group']) && ! empty($item['help']))<p class="m-0 mt-1.5 text-acpm-muted text-[14px]">{{ $item['help'] }}</p>@endif
    @error($errorKey)<p class="field-error">{{ $message }}</p>@enderror
</div>
