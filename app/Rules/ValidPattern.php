<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A regular expression (without delimiters) that compiles, e.g. ^\d{8}-\d$. Used for the format
 * of a document type, which later validates patients' document numbers.
 */
class ValidPattern implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        // A broken pattern makes preg_match return false (and emit a warning we silence).
        if (@preg_match(self::delimit($value), '') === false) {
            $fail('El formato no es una expresión regular válida.');
        }
    }

    public static function delimit(string $pattern): string
    {
        return '/'.str_replace('/', '\/', $pattern).'/u';
    }
}
