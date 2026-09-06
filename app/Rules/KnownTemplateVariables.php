<?php

namespace App\Rules;

use App\Support\VideoMetadata;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An unknown variable is caught here rather than silently interpolated to an
 * empty string, which would only surface as a wrong title on YouTube.
 */
class KnownTemplateVariables implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $unknown = VideoMetadata::unknownVariables($value);

        if ($unknown !== []) {
            $fail(sprintf(
                'Variable(s) inconnue(s) : %s. Disponible(s) : %s.',
                implode(', ', $unknown),
                implode(', ', VideoMetadata::VARIABLES),
            ));
        }
    }
}
