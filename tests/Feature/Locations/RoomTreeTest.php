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

class RoomTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $room = Location::factory()->create();
        Location::factory()->box()->inside($room)->create();

        $this->get(route('locations.show', $room))->assertRedirect(route('login'));
    }

    public function test_another_users_room_cannot_be_found()
    {
        $room = Location::factory()->create();
        Location::factory()->box()->inside($room)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('locations.show', $room))
            ->assertNotFound();
    }

    public function test_a_room_shows_every_location_under_the_one_it_is_inside_with_its_kind_and_description()
    {
        $kitchen = Location::factory()->create();
        $group = Location::factory()->furnitureGroup()->inside($kitchen)->create(['name' => 'Top Cupboards', 'description' => 'Above the worktop']);
        $furniture = Location::factory()->furniture()->inside($group)->create(['name' => 'Top Cupboard 1']);
        $shelf = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1', 'description' => 'Baking tins']);
        $drawer = Location::factory()->drawer()->inside($kitchen)->create(['name' => 'Drawer 1']);

        $this->actingAs($kitchen->user)
            ->get(route('locations.show', $kitchen))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree', [
                $this->node($drawer, 'drawer', 'Drawer'),
                $this->node($group, 'furniture_group', 'Furniture Group', [
                    $this->node($furniture, 'furniture', 'Furniture', [
                        $this->node($shelf, 'shelf', 'Shelf', [
                            $this->node($box, 'box', 'Box'),
                        ]),
                    ]),
                ]),
            ]));
    }

    public function test_every_level_is_in_name_order_with_numbers_in_counting_order()
    {
        $room = Location::factory()->create();
        $cupboards = [];

        foreach (['Cupboard 10', 'cupboard 2', 'Cupboard 1'] as $name) {
            $cupboards[$name] = Location::factory()->furniture()->inside($room)->create(['name' => $name]);
        }

        foreach (['Shelf 10', 'shelf 2', 'Shelf 1'] as $name) {
            Location::factory()->shelf()->inside($cupboards['Cupboard 1'])->create(['name' => $name]);
        }

        $this->actingAs($room->user)
            ->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree', fn ($tree) => $tree->pluck('name')->all() === ['Cupboard 1', 'cupboard 2', 'Cupboard 10'])
                ->where('tree.0.children', fn ($children) => $children->pluck('name')->all() === ['Shelf 1', 'shelf 2', 'Shelf 10']));
    }

    public function test_the_tree_has_only_what_is_inside_that_room()
    {
        $room = Location::factory()->create();
        $box = Location::factory()->box()->inside($room)->create();

        $otherRoom = Location::factory()->for($room->user)->create();
        Location::factory()->box()->inside($otherRoom)->create();
        Location::factory()->box()->inside(Location::factory()->create())->create();

        $this->actingAs($room->user)
            ->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('tree', 1)
                ->where('tree.0.id', $box->id));
    }

    public function test_a_room_with_nothing_inside_has_an_empty_tree_and_kinds_to_add()
    {
        $room = Location::factory()->create();

        $this->actingAs($room->user)
            ->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree', [])
                ->has('children', 0)
                ->has('kinds', 6));
    }

    #[DataProvider('kindsThatAreNotRooms')]
    public function test_only_a_room_has_a_tree(LocationKind $kind)
    {
        $location = Location::factory()->kind($kind)->inside(Location::factory()->create())->create();

        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree', null));
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kindsThatAreNotRooms(): array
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
        $small = $this->roomWithBranches(1);
        $large = $this->roomWithBranches(4);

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
            'children' => $children,
        ];
    }

    /**
     * A room with the given number of furniture groups, each with a location
     * at every level below and two boxes at the bottom.
     */
    private function roomWithBranches(int $branches): Location
    {
        $room = Location::factory()->create();

        for ($branch = 0; $branch < $branches; $branch++) {
            $group = Location::factory()->furnitureGroup()->inside($room)->create();
            $furniture = Location::factory()->furniture()->inside($group)->create();
            $shelf = Location::factory()->shelf()->inside($furniture)->create();
            Location::factory()->count(2)->box()->inside($shelf)->create();
        }

        return $room;
    }

    private function queriesToShow(Location $room): int
    {
        $this->actingAs($room->user);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('locations.show', $room))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
