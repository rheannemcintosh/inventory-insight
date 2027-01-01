<?php

namespace App\Concerns;

use Closure;

trait FitsColumn
{
    /**
     * Fail when the value could not be stored in its column, because it is not
     * valid text or is too long. SQL Server counts most emoji as two characters,
     * which the `max` rule does not.
     */
    protected function fitsColumn(int $max, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max, $message): void {
            if (! is_string($value)) {
                return;
            }

            if (! mb_check_encoding($value, 'UTF-8')) {
                $fail(__('That contains characters that cannot be saved.'));
            } elseif (strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) / 2 > $max) {
                $fail($message);
            }
        };
    }
}
