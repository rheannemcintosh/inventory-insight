<?php

namespace Database\Factories;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A place by default. Every other kind must also be given somewhere to be, such
 * as `Location::factory()->box()->inside($shelf)`.
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'parent_id' => null,
            'kind' => LocationKind::Place,
            'name' => fake()->unique()->words(3, true),
            'description' => null,
        ];
    }

    public function place(): static
    {
        return $this->kind(LocationKind::Place);
    }

    public function room(): static
    {
        return $this->kind(LocationKind::Room);
    }

    public function furnitureGroup(): static
    {
        return $this->kind(LocationKind::FurnitureGroup);
    }

    public function furniture(): static
    {
        return $this->kind(LocationKind::Furniture);
    }

    public function shelf(): static
    {
        return $this->kind(LocationKind::Shelf);
    }

    public function drawer(): static
    {
        return $this->kind(LocationKind::Drawer);
    }

    public function other(): static
    {
        return $this->kind(LocationKind::Other);
    }

    public function box(): static
    {
        return $this->kind(LocationKind::Box);
    }

    public function kind(LocationKind $kind): static
    {
        return $this->state(['kind' => $kind]);
    }

    /**
     * Put the location inside another one, belonging to the same user.
     */
    public function inside(Location $parent): static
    {
        return $this->state([
            'user_id' => $parent->user_id,
            'parent_id' => $parent->id,
        ]);
    }
}
