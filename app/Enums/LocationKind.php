<?php

namespace App\Enums;

/**
 * What a location is, from a whole room down to a single box. The cases are in
 * order from the highest level to the lowest.
 */
enum LocationKind: string
{
    case Room = 'room';
    case FurnitureGroup = 'furniture_group';
    case Furniture = 'furniture';
    case Shelf = 'shelf';
    case Drawer = 'drawer';
    case Other = 'other';
    case Box = 'box';

    /**
     * How deep this kind sits, where 1 is the highest level. Shelves, drawers
     * and other share a level, so none of them can go inside each other.
     */
    public function level(): int
    {
        return match ($this) {
            self::Room => 1,
            self::FurnitureGroup => 2,
            self::Furniture => 3,
            self::Shelf, self::Drawer, self::Other => 4,
            self::Box => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Room => __('Room'),
            self::FurnitureGroup => __('Furniture Group'),
            self::Furniture => __('Furniture'),
            self::Shelf => __('Shelf'),
            self::Drawer => __('Drawer'),
            self::Other => __('Other'),
            self::Box => __('Box'),
        };
    }

    /**
     * Whether a location of the given kind can go inside one of this kind. It
     * must be from a lower level, but levels can be skipped.
     */
    public function canContain(self $kind): bool
    {
        return $kind->level() > $this->level();
    }

    /**
     * Every kind that can go inside one of this kind, in order.
     *
     * @return list<self>
     */
    public function containableKinds(): array
    {
        return array_values(array_filter(self::cases(), $this->canContain(...)));
    }
}
