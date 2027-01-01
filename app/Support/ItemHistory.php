<?php

namespace App\Support;

use App\Enums\ItemUse;
use App\Models\Item;
use Spatie\Activitylog\Models\Activity;

/**
 * The changes made to an item, including moves. The "accurate as of" date is as
 * it was saved, such as 2026-12-30, for the page to show as it does elsewhere.
 *
 * @extends History<Item>
 */
final class ItemHistory extends History
{
    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'use' => __('Type of use'),
            'quantity' => __('Quantity'),
            'accurate_on' => __('Accurate as of'),
            'location_id' => __('Location'),
        ];
    }

    /**
     * A type of use shows as its name in the app. A move shows the names the
     * two locations had at the time, which were saved with it.
     */
    protected function value(Activity $activity, string $field, string $side): ?string
    {
        $value = parent::value($activity, $field, $side);

        return match ($field) {
            'use' => ItemUse::tryFrom((string) $value)?->label() ?? $value,
            'location_id' => $activity->properties['moved'][$side === 'old' ? 'from' : 'to'] ?? null,
            default => $value,
        };
    }
}
