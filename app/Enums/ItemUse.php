<?php

namespace App\Enums;

/**
 * How an item gets used, which says what should happen to it in the end.
 */
enum ItemUse: string
{
    case UseUp = 'use_up';
    case UseUntilEmpty = 'use_until_empty';
    case Keep = 'keep';

    public function label(): string
    {
        return match ($this) {
            self::UseUp => __('Use Up'),
            self::UseUntilEmpty => __('Use Until Empty'),
            self::Keep => __('Keep'),
        };
    }
}
