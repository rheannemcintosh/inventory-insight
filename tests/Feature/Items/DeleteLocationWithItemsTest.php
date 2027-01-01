<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DeleteLocationWithItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_kind_of_location_says_how_many_items_are_in_it_at_every_level()
    {
        $locations = $this->placeWithEveryLevel();
        $locations->each(fn (Location $location) => Item::factory()->for($location)->create());
        // Another of the user's places, and another user's.
        Item::factory()->for(Location::factory()->for($locations[0]->user)->create())->create();
        Item::factory()->create();

        $this->actingAs($locations[0]->user);

        // The place has one at each of the six levels, and the box only its own.
        foreach ($locations as $level => $location) {
            $this->assertCounts($location, 5 - $level, 6 - $level);
        }
    }

    public function test_an_item_counts_once_whatever_its_quantity()
    {
        $box = Location::factory()->box()->inside(Location::factory()->create())->create();
        Item::factory()->for($box)->create(['quantity' => 12]);

        $this->actingAs($box->user);

        $this->assertCounts($box, 0, 1);

        Item::factory()->for($box)->create(['quantity' => 0]);

        $this->assertCounts($box, 0, 2);
    }

    public function test_a_location_with_no_items_inside_counts_none()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();
        Item::factory()->for($place)->create();

        $this->actingAs($place->user);

        $this->assertCounts($box, 0, 0);
    }

    public function test_the_counts_can_be_loaded_again_by_themselves_to_include_an_item_added_in_another_tab()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(function (AssertableInertia $page) use ($box) {
                $page->where('insideItemCount', 0);

                Item::factory()->for($box)->create();

                $page->reloadOnly(['insideCount', 'insideItemCount'], fn (AssertableInertia $reload) => $reload
                    ->where('insideCount', 1)
                    ->where('insideItemCount', 1)
                    ->missing('items'));
            });
    }

    public function test_counting_the_items_does_not_take_a_query_for_each_location_or_item()
    {
        $place = Location::factory()->create();
        Location::factory()->count(5)->shelf()->inside($place)->create()
            ->each(fn (Location $shelf) => Item::factory()->count(2)->for($shelf)->create());

        DB::enableQueryLog();

        $this->assertSame(10, $place->loadEverythingInside()->countItemsInside());
        // The shelves and then nothing inside them, and the items in the place
        // and on the shelves.
        $this->assertCount(4, DB::getQueryLog());
    }

    public function test_deleting_a_location_deletes_the_items_in_it_and_in_everything_inside_it()
    {
        $place = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($place)->create();
        $box = Location::factory()->box()->inside($shelf)->create();
        $deleted = [Item::factory()->for($shelf)->create(), Item::factory()->for($box)->create()];
        $kept = Item::factory()->for($place)->create();

        $this->actingAs($place->user)
            ->delete(route('locations.destroy', $shelf))
            ->assertRedirect(route('locations.show', $place));

        $this->assertModelMissing($shelf);
        $this->assertModelMissing($box);
        $this->assertModelMissing($deleted[0]);
        $this->assertModelMissing($deleted[1]);
        $this->assertModelExists($kept);
    }

    private function assertCounts(Location $location, int $locations, int $items): void
    {
        $this->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('insideCount', $locations)
                ->where('insideItemCount', $items));
    }

    /**
     * A place with one location at every level below it, each inside the last.
     *
     * @return Collection<int, Location>
     */
    private function placeWithEveryLevel(): Collection
    {
        $place = Location::factory()->create();
        $room = Location::factory()->room()->inside($place)->create();
        $group = Location::factory()->furnitureGroup()->inside($room)->create();
        $furniture = Location::factory()->furniture()->inside($group)->create();
        $shelf = Location::factory()->shelf()->inside($furniture)->create();
        $box = Location::factory()->box()->inside($shelf)->create();

        return collect([$place, $room, $group, $furniture, $shelf, $box]);
    }
}
