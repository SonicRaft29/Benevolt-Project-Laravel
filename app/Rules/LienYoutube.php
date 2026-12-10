<?php

namespace App\Rules;

use App\Support\Youtube;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class LienYoutube implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Youtube::identifiant($value) === null) {
            $fail('Indiquez un lien vers une vidéo YouTube valide (youtube.com ou youtu.be).');
        }
    }
}
