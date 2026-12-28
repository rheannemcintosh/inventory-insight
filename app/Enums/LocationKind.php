<?php

namespace App\Enums;

/**
 * What a location is, from a whole place, such as a home or an
 * office, down to a single box. The cases are in
 * order from the highest level to the lowest.
 */
enum LocationKind: string
{
    case Place = 'place';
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
            self::Place => 1,
            self::Room => 2,
            self::FurnitureGroup => 3,
            self::Furniture => 4,
            self::Shelf, self::Drawer, self::Other => 5,
            self::Box => 6,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Place => __('Place'),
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
