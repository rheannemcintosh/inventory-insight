<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShowLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $place = Location::factory()->create();

        $this->get(route('locations.show', $place))->assertRedirect(route('login'));
    }

    public function test_a_location_shows_its_name_description_and_kind()
    {
        $place = Location::factory()->create(['name' => 'Kitchen', 'description' => 'Food and crockery']);

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location', [
                    'id' => $place->id,
                    'name' => 'Kitchen',
                    'description' => 'Food and crockery',
                    'kindLabel' => 'Place',
                ])
                ->has('children', 0));
    }

    public function test_a_location_lists_only_what_is_directly_inside_it()
    {
        $place = Location::factory()->create();
        $group = Location::factory()->furnitureGroup()->inside($place)->create([
            'name' => 'Top Cupboards',
            'description' => 'Baking tins and trays',
        ]);
        Location::factory()->furniture()->inside($group)->create();
        Location::factory()->for($place->user)->create();

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('children', [[
                'id' => $group->id,
                'name' => 'Top Cupboards',
                'description' => 'Baking tins and trays',
                'kindLabel' => 'Furniture Group',
            ]]));
    }

    public function test_what_is_inside_is_listed_by_name_with_numbers_in_counting_order()
    {
        $place = Location::factory()->create();

        foreach (['Box 10', 'box 2', 'Box 1', 'airer'] as $name) {
            Location::factory()->box()->inside($place)->create(['name' => $name]);
        }

        $this->actingAs($place->user)
            ->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('children', fn ($children) => $children->pluck('name')->all() === ['airer', 'Box 1', 'box 2', 'Box 10']));
    }

    public function test_the_full_path_runs_from_the_place_down_to_the_location()
    {
        $flat = Location::factory()->create(['name' => 'Current Flat']);
        $kitchen = Location::factory()->room()->inside($flat)->create(['name' => 'Kitchen']);
        $group = Location::factory()->furnitureGroup()->inside($kitchen)->create(['name' => 'Top Cupboards']);
        $furniture = Location::factory()->furniture()->inside($group)->create(['name' => 'Top Cupboard 1']);
        $shelf = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($kitchen->user)
            ->get(route('locations.show', $box))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('path', [
                ['id' => $flat->id, 'name' => 'Current Flat'],
                ['id' => $kitchen->id, 'name' => 'Kitchen'],
                ['id' => $group->id, 'name' => 'Top Cupboards'],
                ['id' => $furniture->id, 'name' => 'Top Cupboard 1'],
                ['id' => $shelf->id, 'name' => 'Shelf 1'],
                ['id' => $box->id, 'name' => 'Box 1'],
            ]));
    }

    /**
     * @param  list<string>  $offered
     */
    #[DataProvider('offeredKinds')]
    public function test_only_kinds_that_can_go_inside_are_offered(LocationKind $kind, array $offered)
    {
        $location = Location::factory()->create();

        if ($kind !== LocationKind::Place) {
            $location = Location::factory()->kind($kind)->inside($location)->create();
        }

        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('kinds', fn ($kinds) => $kinds->pluck('label', 'value')->all() === array_intersect_key([
                    'room' => 'Room',
                    'furniture_group' => 'Furniture Group',
                    'furniture' => 'Furniture',
                    'shelf' => 'Shelf',
                    'drawer' => 'Drawer',
                    'other' => 'Other',
                    'box' => 'Box',
                ], array_flip($offered))));
    }

    /**
     * @return array<string, array{LocationKind, list<string>}>
     */
    public static function offeredKinds(): array
    {
        return [
            'a place' => [LocationKind::Place, ['room', 'furniture_group', 'furniture', 'shelf', 'drawer', 'other', 'box']],
            'a room' => [LocationKind::Room, ['furniture_group', 'furniture', 'shelf', 'drawer', 'other', 'box']],
            'a furniture group' => [LocationKind::FurnitureGroup, ['furniture', 'shelf', 'drawer', 'other', 'box']],
            'furniture' => [LocationKind::Furniture, ['shelf', 'drawer', 'other', 'box']],
            'a shelf' => [LocationKind::Shelf, ['box']],
            'a drawer' => [LocationKind::Drawer, ['box']],
            'other' => [LocationKind::Other, ['box']],
            'a box offers nothing' => [LocationKind::Box, []],
        ];
    }

    public function test_another_users_location_cannot_be_found()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();

        $this->actingAs(User::factory()->create());

        $this->get(route('locations.show', $place))->assertNotFound();
        $this->get(route('locations.show', $box))->assertNotFound();
    }

    public function test_nobody_can_tell_that_another_users_location_exists()
    {
        config(['app.debug' => false]);
        $place = Location::factory()->create();
        $this->actingAs(User::factory()->create());

        $anothers = $this->getJson(route('locations.show', $place))->assertNotFound();
        $unused = $this->getJson(route('locations.show', $place->id + 1))->assertNotFound();

        $this->assertSame($anothers->getContent(), $unused->getContent());
    }

    #[DataProvider('unknownIds')]
    public function test_a_location_that_does_not_exist_cannot_be_found(string $id)
    {
        $this->actingAs(User::factory()->create())
            ->get("/locations/{$id}")
            ->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownIds(): array
    {
        return [
            'an unused id' => ['999999999'],
            'an id too big for the database' => ['99999999999999999999'],
            'not an id' => ['kitchen'],
        ];
    }
}
