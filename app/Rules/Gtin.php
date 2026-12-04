<?php

namespace App\Rules;

use App\Support\CodigoBarras;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Gtin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! CodigoBarras::gtinValido(is_string($value) ? $value : null)) {
            $fail('O código de barras informado não é válido (confira o último dígito).');
        }
    }
}
