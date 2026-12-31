<?php

namespace App\Exceptions;

use App\Enums\LocationKind;
use DomainException;

/**
 * Thrown when saving a location or an item would put it somewhere it cannot go.
 */
class InvalidLocationPlacement extends DomainException
{
    public static function placeInsideLocation(): self
    {
        return new self('A place cannot be inside another location.');
    }

    public static function notInsideLocation(LocationKind $kind): self
    {
        return new self("A location of kind [{$kind->value}] must be inside another location.");
    }

    public static function insideItself(): self
    {
        return new self('A location cannot be inside itself.');
    }

    public static function insideAnotherUsersLocation(): self
    {
        return new self("A location cannot be inside another user's location.");
    }

    public static function itemMovedToAnotherUser(): self
    {
        return new self("An item cannot be moved into another user's location.");
    }

    public static function kindCannotContain(LocationKind $parent, LocationKind $child): self
    {
        return new self("A location of kind [{$child->value}] cannot be inside one of kind [{$parent->value}].");
    }
}
