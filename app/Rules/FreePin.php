<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The PIN alone says who logs in, so two accounts can't share one. For the admin's forms only: an account must not learn which PINs are used (see PinController). */
class FreePin implements ValidationRule
{
    public function __construct(private ?int $exceptId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (preg_match('/^\d{4}$/', (string) $value) && User::pinTaken((string) $value, $this->exceptId)) {
            $fail('This PIN is already used. Choose another one.');
        }
    }
}
