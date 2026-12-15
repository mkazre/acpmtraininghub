@props(['name' => 'name', 'phone' => 'phone', 'value' => null])
<div class="sm:col-span-2">
    <label for="{{ $name }}" class="field-label">Company name</label>
    <input id="{{ $name }}" name="{{ $name }}" value="{{ $value }}" required autocomplete="organization" class="field">
    @error($name)<p class="field-error">{{ $message }}</p>@enderror
</div>
<div>
    <label for="registration_no" class="field-label">Registration number <span class="font-normal text-acpm-muted">(optional)</span></label>
    <input id="registration_no" name="registration_no" value="{{ old('registration_no') }}" class="field">
</div>
<div>
    <label for="vat_number" class="field-label">VAT number <span class="font-normal text-acpm-muted">(optional)</span></label>
    <input id="vat_number" name="vat_number" value="{{ old('vat_number') }}" class="field">
</div>
<div>
    <label for="{{ $phone }}" class="field-label">Company phone <span class="font-normal text-acpm-muted">(optional)</span></label>
    <input id="{{ $phone }}" type="tel" name="{{ $phone }}" value="{{ old($phone) }}" class="field">
</div>
<div>
    <label for="address" class="field-label">Company address <span class="font-normal text-acpm-muted">(optional)</span></label>
    <input id="address" name="address" value="{{ old('address') }}" class="field">
</div>
