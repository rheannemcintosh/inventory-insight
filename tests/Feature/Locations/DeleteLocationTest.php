<?php

namespace Tests\Feature\Locations;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DeleteLocationTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND_TOAST = [
        'type' => 'error',
        'message' => 'That location can\'t be found. It may have already been deleted.',
    ];

    public function test_guests_cannot_delete_a_location()
    {
        $place = Location::factory()->create();

        $this->delete(route('locations.destroy', $place))->assertRedirect(route('login'));

        $this->assertModelExists($place);
    }

    public function test_the_page_says_how_many_locations_are_inside_at_every_level()
    {
        $place = Location::factory()->create();
        $furniture = Location::factory()->furniture()->inside($place)->create();
        $shelves = Location::factory()->count(2)->shelf()->inside($furniture)->create();
        $box = Location::factory()->box()->inside($shelves[0])->create();
        Location::factory()->box()->inside(Location::factory()->for($place->user)->create())->create();

        $this->actingAs($place->user);

        foreach ([[$place, 4], [$furniture, 3], [$shelves[0], 1], [$box, 0]] as [$location, $count]) {
            $this->get(route('locations.show', $location))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('insideCount', $count));
        }
    }

    public function test_counting_what_is_inside_does_not_take_a_query_for_each_location()
    {
        $place = Location::factory()->create();
        $shelves = Location::factory()->count(5)->shelf()->inside($place)->create();
        $shelves->each(fn (Location $shelf) => Location::factory()->count(2)->box()->inside($shelf)->create());

        DB::enableQueryLog();

        $this->assertSame(15, $place->loadEverythingInside()->countInside());
        // The shelves, the boxes and then nothing inside the boxes, and the
        // items in the place, on the shelves and in the boxes.
        $this->assertCount(6, DB::getQueryLog());
    }

    public function test_deleting_a_location_deletes_everything_inside_it_and_shows_the_location_it_was_inside()
    {
        $furniture = Location::factory()->furniture()->inside(Location::factory()->create())->create();
        $shelf = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create();

        $this->actingAs($shelf->user)
            ->delete(route('locations.destroy', $shelf))
            ->assertRedirect(route('locations.show', $furniture))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Shelf 1 deleted.']);

        $this->assertModelMissing($shelf);
        $this->assertModelMissing($box);
        $this->assertModelExists($furniture);
    }

    public function test_deleting_a_place_deletes_everything_inside_it_and_shows_the_locations_page()
    {
        $place = Location::factory()->create(['name' => 'Kitchen']);
        $drawer = Location::factory()->drawer()->inside($place)->create();
        Location::factory()->box()->inside($drawer)->create();

        $this->actingAs($place->user)
            ->delete(route('locations.destroy', $place))
            ->assertRedirect(route('locations.index'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kitchen deleted.']);

        $this->assertDatabaseEmpty('locations');
    }

    public function test_deleting_a_shelf_leaves_the_other_shelf_and_everything_inside_it_unchanged()
    {
        $furniture = Location::factory()->furniture()->inside(Location::factory()->create())->create();
        $shelfOne = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        Location::factory()->box()->inside($shelfOne)->create(['name' => 'Box 1']);
        $shelfTwo = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 2']);
        $boxOnShelfTwo = Location::factory()->box()->inside($shelfTwo)->create(['name' => 'Box 1']);

        $before = [$shelfTwo->refresh()->getAttributes(), $boxOnShelfTwo->refresh()->getAttributes()];

        $this->actingAs($shelfOne->user)->delete(route('locations.destroy', $shelfOne));

        $this->assertModelMissing($shelfOne);
        $this->assertSame($before, [$shelfTwo->refresh()->getAttributes(), $boxOnShelfTwo->refresh()->getAttributes()]);
    }

    public function test_deleting_a_location_that_was_already_deleted_says_it_cannot_be_found()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();
        $box->delete();

        $this->actingAs($place->user)
            ->delete(route('locations.destroy', $box))
            ->assertRedirect(route('locations.index'))
            ->assertInertiaFlash('toast', self::NOT_FOUND_TOAST);

        $this->assertModelExists($place);
    }

    public function test_another_users_location_cannot_be_deleted_and_looks_like_one_that_does_not_exist()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();

        $this->actingAs(User::factory()->create());

        foreach ([$place, $box] as $location) {
            $this->delete(route('locations.destroy', $location))
                ->assertRedirect(route('locations.index'))
                ->assertInertiaFlash('toast', self::NOT_FOUND_TOAST);
        }

        $this->assertDatabaseCount('locations', 2);
    }
}
