<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A login PIN (admin or account): exactly 4 digits, and not an obvious one like 0000 or 1234. */
class AdminPin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = (string) $value;

        if (! preg_match('/^\d{4}$/', $pin)) {
            $fail('The PIN must be exactly 4 digits.');

            return;
        }

        $sameDigits = count(array_unique(str_split($pin))) === 1;
        $straight = str_contains('0123456789', $pin) || str_contains('9876543210', $pin);

        if ($sameDigits || $straight) {
            $fail('Choose a less obvious PIN (not 0000, 1234, 9876 or similar).');
        }
    }
}
