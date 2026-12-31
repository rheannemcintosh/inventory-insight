<?php

namespace Database\Factories;

use App\Enums\ItemUse;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An item in a place of its own by default. Put it in another location with
 * `Item::factory()->for($shelf)`.
 *
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory(),
            'name' => fake()->unique()->words(3, true),
            'quantity' => 1,
            'use' => ItemUse::Keep,
            'accurate_on' => today()->toDateString(),
        ];
    }
}
