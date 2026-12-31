<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ItemListTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_location_shows_only_the_items_directly_in_it_apart_from_the_locations_inside()
    {
        $drawer = Location::factory()->drawer()->inside(Location::factory()->create())->create();
        $item = Item::factory()->for($drawer)->create([
            'name' => 'Face serum',
            'quantity' => 2,
            'use' => ItemUse::UseUntilEmpty,
            'accurate_on' => '2026-12-30',
        ]);
        $box = Location::factory()->box()->inside($drawer)->create();
        Item::factory()->for($box)->create();
        Item::factory()->for($drawer->parent)->create();

        $this->actingAs($drawer->user)
            ->get(route('locations.show', $drawer))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items', [[
                    'id' => $item->id,
                    'name' => 'Face serum',
                    'quantity' => 2,
                    'use' => 'use_until_empty',
                    'useLabel' => 'Use Until Empty',
                    'accurateOn' => '2026-12-30',
                ]])
                ->has('children', 1)
                ->where('children.0.id', $box->id));
    }

    public function test_items_are_listed_by_name_with_numbers_in_counting_order()
    {
        $location = Location::factory()->create();

        foreach (['Cable 10', 'cable 2', 'Cable 1', 'batteries'] as $name) {
            Item::factory()->for($location)->create(['name' => $name]);
        }

        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items', fn ($items) => $items->pluck('name')->all() === ['batteries', 'Cable 1', 'cable 2', 'Cable 10']));
    }

    public function test_a_location_with_no_items_has_an_empty_list_and_the_types_of_use_to_add_one()
    {
        $location = Location::factory()->create();

        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 0)
                ->where('itemUses', [
                    ['value' => 'use_up', 'label' => 'Use Up', 'example' => 'cotton wool pads or passata'],
                    ['value' => 'use_until_empty', 'label' => 'Use Until Empty', 'example' => 'face serum'],
                    ['value' => 'keep', 'label' => 'Keep', 'example' => 'scissors'],
                ]));
    }

    public function test_another_user_cannot_see_the_items_in_a_location()
    {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('locations.show', $item->location))
            ->assertNotFound()
            ->assertDontSee($item->name);
    }
}
