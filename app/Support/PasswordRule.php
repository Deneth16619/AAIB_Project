<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordRule
{
    public const HINT = 'At least 8 characters, with letters and numbers.';

    /** One rule for registration, new users, password resets and the profile page. */
    public static function rules(): array
    {
        return ['required', 'string', 'confirmed', 'max:72', Password::min(8)->letters()->numbers()];
    }
}
