<?php

namespace App\Concerns;

trait SortsByName
{
    /**
     * Sort by name the way a person would, ignoring upper and lower case and
     * with numbers in counting order, so Bedroom 2 comes before Bedroom 10.
     */
    public function inNameOrder(): static
    {
        return $this->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
