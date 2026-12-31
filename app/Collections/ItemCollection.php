<?php

namespace App\Collections;

use App\Concerns\SortsByName;
use App\Models\Item;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends Collection<int, Item>
 */
class ItemCollection extends Collection
{
    use SortsByName;
}
