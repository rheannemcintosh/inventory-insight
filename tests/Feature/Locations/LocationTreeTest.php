<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $place = Location::factory()->create();
        Location::factory()->box()->inside($place)->create();

        $this->get(route('locations.show', $place))->assertRedirect(route('login'));
    }

    public function test_another_users_place_cannot_be_found()
    {
        $place = Location::factory()->create();
        Location::factory()->box()->inside($place)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('locations.show', $place))
            ->assertNotFound();
    }

    public function test_a_place_shows_every_location_under_the_one_it_is_inside_with_its_kind_and_description()
    {
        $flat = Location::factory()->create();
        $kitchen = Location::factory()->room()->inside($flat)->create(['name' => 'Kitchen']);
        $group = Location::factory()->furnitureGroup()->inside($kitchen)->create(['name' => 'Top Cupboards', 'description' => 'Above the worktop']);
        $furniture = Location::factory()->furniture()->inside($group)->create(['name' => 'Top Cupboard 1']);
        $shelf = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1', 'description' => 'Baking tins']);
        $drawer = Location::factory()->drawer()->inside($kitchen)->create(['name' => 'Drawer 1']);

        $this->actingAs($flat->user)
            ->get(route('locations.show', $flat))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree', [$this->node($kitchen, 'room', 'Room', [
                $this->node($drawer, 'drawer', 'Drawer'),
                $this->node($group, 'furniture_group', 'Furniture Group', [
                    $this->node($furniture, 'furniture', 'Furniture', [
                        $this->node($shelf, 'shelf', 'Shelf', [
                            $this->node($box, 'box', 'Box'),
                        ]),
                    ]),
                ]),
            ])]));
    }

    public function test_a_room_shows_everything_inside_it_too()
    {
        $kitchen = Location::factory()->room()->inside(Location::factory()->create())->create(['name' => 'Kitchen']);
        $shelf = Location::factory()->shelf()->inside($kitchen)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($kitchen->user)
            ->get(route('locations.show', $kitchen))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree', [
                $this->node($shelf, 'shelf', 'Shelf', [$this->node($box, 'box', 'Box')]),
            ]));
    }

    public function test_every_level_is_in_name_order_with_numbers_in_counting_order()
    {
        $place = Location::factory()->create();
        $cupboards = [];

        foreach (['Cupboard 10', 'cupboard 2', 'Cupboard 1'] as $name) {
            $cupboards[$name] = Location::factory()->furniture()->inside($place)->create(['name' => $name]);
        }

        foreach (['Shelf 10', 'shelf 2', 'Shelf 1'] as $name) {
            Location::factory()->shelf()->inside($cupboards['Cupboard 1'])->create(['name' => $name]);
        }

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree', fn ($tree) => $tree->pluck('name')->all() === ['Cupboard 1', 'cupboard 2', 'Cupboard 10'])
                ->where('tree.0.children', fn ($children) => $children->pluck('name')->all() === ['Shelf 1', 'shelf 2', 'Shelf 10']));
    }

    public function test_the_tree_has_only_what_is_inside_that_place()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();

        $otherPlace = Location::factory()->for($place->user)->create();
        Location::factory()->box()->inside($otherPlace)->create();
        Location::factory()->box()->inside(Location::factory()->create())->create();

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('tree', 1)
                ->where('tree.0.id', $box->id));
    }

    public function test_a_place_with_nothing_inside_has_an_empty_tree_and_kinds_to_add()
    {
        $place = Location::factory()->create();

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree', [])
                ->has('children', 0)
                ->has('kinds', 7));
    }

    #[DataProvider('kindsWithoutATree')]
    public function test_only_a_place_or_a_room_has_a_tree(LocationKind $kind)
    {
        $location = Location::factory()->kind($kind)->inside(Location::factory()->create())->create();

        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree', null));
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kindsWithoutATree(): array
    {
        return [
            'a furniture group' => [LocationKind::FurnitureGroup],
            'furniture' => [LocationKind::Furniture],
            'a shelf' => [LocationKind::Shelf],
            'a drawer' => [LocationKind::Drawer],
            'other' => [LocationKind::Other],
            'a box' => [LocationKind::Box],
        ];
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_locations()
    {
        $small = $this->placeWithBranches(1);
        $large = $this->placeWithBranches(4);

        $this->assertSame($this->queriesToShow($small), $this->queriesToShow($large));
    }

    /**
     * A location as it is sent in the tree.
     *
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function node(Location $location, string $kind, string $kindLabel, array $children = []): array
    {
        return [
            'id' => $location->id,
            'name' => $location->name,
            'description' => $location->description,
            'kind' => $kind,
            'kindLabel' => $kindLabel,
            'items' => [],
            'children' => $children,
        ];
    }

    /**
     * A place with the given number of rooms, each with a location
     * at every level below and two boxes at the bottom.
     */
    private function placeWithBranches(int $branches): Location
    {
        $place = Location::factory()->create();

        for ($branch = 0; $branch < $branches; $branch++) {
            $room = Location::factory()->room()->inside($place)->create();
            $group = Location::factory()->furnitureGroup()->inside($room)->create();
            $furniture = Location::factory()->furniture()->inside($group)->create();
            $shelf = Location::factory()->shelf()->inside($furniture)->create();
            Location::factory()->count(2)->box()->inside($shelf)->create();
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
}
