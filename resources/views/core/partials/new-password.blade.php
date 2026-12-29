{{-- Passwords are never put back into the form after an error. --}}
<div>
    <label for="password">New password</label>
    <input id="password" name="password" type="password" autocomplete="new-password" required maxlength="72" aria-describedby="password-hint @error('password') password-error @enderror">
    <p class="mt-1 text-sm" id="password-hint">{{ App\Support\PasswordRule::HINT }}</p>
    @error('password')<p class="mt-1 text-sm text-red-800!" id="password-error">{{ $message }}</p>@enderror
    <label for="password_confirmation">New password again</label>
    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required maxlength="72">
</div>
