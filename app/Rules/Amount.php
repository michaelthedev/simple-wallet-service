<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class Amount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $amount = filter_var($value, FILTER_VALIDATE_INT);

        if ($amount === false || $amount < 1) {
            $fail('The :attribute must be a whole number in kobo, greater than zero.');
        }
    }
}
