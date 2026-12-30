<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * When something was created and last changed, for a page to show.
 *
 * @phpstan-type TimestampValues array{created: string|null, updated: string|null}
 */
final class Timestamps
{
    /**
     * Both dates are in UTC, for the browser to show in the time zone the
     * user's device is set to. Updated is null when the model has not been
     * changed since it was created.
     *
     * @return TimestampValues
     */
    public static function of(Model $model): array
    {
        $created = $model->getAttribute('created_at');
        $updated = $model->getAttribute('updated_at');

        return [
            'created' => $created?->toJSON(),
            'updated' => $created !== null && $updated?->equalTo($created) ? null : $updated?->toJSON(),
        ];
    }
}
