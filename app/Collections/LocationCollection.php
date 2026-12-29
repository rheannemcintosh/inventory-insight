<?php

namespace App\Collections;

use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends Collection<int, Location>
 */
class LocationCollection extends Collection
{
    /**
     * Sort by name the way a person would, ignoring upper and lower case and
     * with numbers in counting order, so Bedroom 2 comes before Bedroom 10.
     */
    public function inNameOrder(): static
    {
        return $this->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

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
