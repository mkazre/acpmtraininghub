<div>
    <label for="password" class="field-label">Password</label>
    <input id="password" type="password" name="password" required autocomplete="new-password" class="field">
    <p class="field-help">At least 8 characters with letters and numbers.</p>
    @error('password')<p class="field-error">{{ $message }}</p>@enderror
</div>
<div>
    <label for="password_confirmation" class="field-label">Confirm password</label>
    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field">
</div>
