<?php

namespace App\Rules;

use App\Support\StudentIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TripartiteFullName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! StudentIdentity::isTripartiteName($value)) {
            $fail(StudentIdentity::tripartiteNameMessage());
        }
    }
}
