<?php

namespace App\Support;

use App\Models\Item;

/**
 * An item's own details, for a page to show.
 *
 * @phpstan-type ItemValues array{id: int, name: string, quantity: int, use: string, useLabel: string, accurateOn: string}
 */
final class ItemDetails
{
    /**
     * The "accurate as of" date is only a date, such as 2026-12-30, and is the
     * same day in every time zone.
     *
     * @return ItemValues
     */
    public static function of(Item $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'quantity' => $item->quantity,
            'use' => $item->use->value,
            'useLabel' => $item->use->label(),
            'accurateOn' => $item->accurate_on->toDateString(),
        ];
    }
}
