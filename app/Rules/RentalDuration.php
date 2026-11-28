<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RentalDuration implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $min = (int) config('rental.min_minutes');
        $max = (int) config('rental.max_minutes');
        $step = (int) config('rental.step_minutes');

        if (! is_numeric($value) || (int) $value < $min || (int) $value > $max || (int) $value % $step !== 0) {
            $fail("Durasi harus kelipatan {$step} menit, antara {$min} dan {$max} menit.");
        }
    }
}