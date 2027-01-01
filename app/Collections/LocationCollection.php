<?php

namespace App\Collections;

use App\Concerns\SortsByName;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends Collection<int, Location>
 */
class LocationCollection extends Collection
{
    use SortsByName;

    /**
     * Sort a user's locations as they are in the tree, with each one followed by
     * everything inside it, and every level in name order.
     */
    public function inTreeOrder(): self
    {
        $inside = $this->inNameOrder()->toBase()->groupBy('parent_id');

        $ordered = [];
        $add = function (int|string $parentId) use (&$add, &$ordered, $inside): void {
            foreach ($inside[$parentId] ?? [] as $location) {
                $ordered[] = $location;
                $add($location->id);
            }
        };

        // Places are not inside anything, which groups them under an empty key.
        $add('');

        return new self($ordered);
    }
}
