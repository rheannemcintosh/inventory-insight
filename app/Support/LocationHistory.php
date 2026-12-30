<?php

namespace App\Support;

use App\Enums\LocationKind;
use App\Models\Location;
use Spatie\Activitylog\Models\Activity;

/**
 * The changes made to a location itself, including moves, but not to anything
 * inside it.
 *
 * @extends History<Location>
 */
final class LocationHistory extends History
{
    protected function labels(): array
    {
        return [
            'kind' => __('Kind'),
            'name' => __('Name'),
            'description' => __('Description'),
            'parent_id' => __('Inside'),
        ];
    }

    /**
     * A kind shows as its name in the app. A move shows the names the two
     * locations had at the time, which were saved with it.
     */
    protected function value(Activity $activity, string $field, string $side): ?string
    {
        $value = parent::value($activity, $field, $side);

        return match ($field) {
            'kind' => LocationKind::tryFrom((string) $value)?->label() ?? $value,
            'parent_id' => $activity->properties['moved'][$side === 'old' ? 'from' : 'to'] ?? null,
            default => $value,
        };
    }
}
