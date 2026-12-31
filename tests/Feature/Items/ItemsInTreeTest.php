<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ItemsInTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_place_shows_each_item_under_the_location_it_is_in_at_every_level()
    {
        $locations = $this->placeWithEveryLevel();
        $items = array_map(
            fn (Location $location): Item => Item::factory()->for($location)->create(['quantity' => 4]),
            array_slice($locations, 1),
        );

        $this->actingAs($locations[0]->user)
            ->get(route('locations.show', $locations[0]))
            ->assertInertia(function (AssertableInertia $page) use ($items) {
                $path = 'tree.0';

                foreach ($items as $item) {
                    $page->where("{$path}.id", $item->location_id)
                        ->where("{$path}.items", [['id' => $item->id, 'name' => $item->name, 'quantity' => 4]]);
                    $path .= '.children.0';
                }
            });
    }

    public function test_a_room_shows_the_items_inside_it_but_does_not_repeat_its_own()
    {
        $room = Location::factory()->room()->inside(Location::factory()->create())->create();
        $box = Location::factory()->box()->inside($room)->create();
        $inRoom = Item::factory()->for($room)->create();
        $inBox = Item::factory()->for($box)->create();

        $this->actingAs($room->user)
            ->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('tree', 1)
                ->has('tree.0.items', 1)
                ->where('tree.0.items.0.id', $inBox->id)
                ->has('items', 1)
                ->where('items.0.id', $inRoom->id));
    }

    public function test_the_items_in_a_location_are_kept_apart_from_the_locations_inside_it()
    {
        $place = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($place)->create();
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Passata']);
        $item = Item::factory()->for($shelf)->create(['name' => 'Passata']);

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('tree.0.items', 1)
                ->where('tree.0.items.0.id', $item->id)
                ->has('tree.0.children', 1)
                ->where('tree.0.children.0.id', $box->id)
                ->where('tree.0.children.0.items', []));
    }

    public function test_the_items_in_a_location_are_in_name_order_with_numbers_in_counting_order()
    {
        $box = Location::factory()->box()->inside(Location::factory()->create())->create();

        foreach (['Cable 10', 'cable 2', 'Cable 1', 'batteries'] as $name) {
            Item::factory()->for($box)->create(['name' => $name]);
        }

        $this->actingAs($box->user)
            ->get(route('locations.show', $box->parent))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree.0.items', fn ($items) => $items->pluck('name')->all() === ['batteries', 'Cable 1', 'cable 2', 'Cable 10']));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_locations_or_items()
    {
        $this->assertSame(
            $this->queriesToShow($this->placeWithItems(1, 1)),
            $this->queriesToShow($this->placeWithItems(4, 3)),
        );
    }

    /**
     * A place with the given number of shelves, each with a box in it, and the
     * given number of items in every one of them.
     */
    private function placeWithItems(int $shelves, int $items): Location
    {
        $place = Location::factory()->create();

        for ($shelf = 0; $shelf < $shelves; $shelf++) {
            $box = Location::factory()->box()
                ->inside(Location::factory()->shelf()->inside($place)->create())
                ->create();

            Item::factory()->count($items)->for($box)->create();
            Item::factory()->count($items)->for($box->parent)->create();
        }

        return $place;
    }

    private function queriesToShow(Location $place): int
    {
        $this->actingAs($place->user);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('locations.show', $place))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * A place with one location at every level below it, each inside the last.
     *
     * @return list<Location>
     */
    private function placeWithEveryLevel(): array
    {
        $place = Location::factory()->create();
        $room = Location::factory()->room()->inside($place)->create();
        $group = Location::factory()->furnitureGroup()->inside($room)->create();
        $furniture = Location::factory()->furniture()->inside($group)->create();
        $shelf = Location::factory()->shelf()->inside($furniture)->create();
        $box = Location::factory()->box()->inside($shelf)->create();

        return [$place, $room, $group, $furniture, $shelf, $box];
    }
}
