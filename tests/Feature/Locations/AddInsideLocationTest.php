<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AddInsideLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_add_anything()
    {
        $place = Location::factory()->create();

        $this->post(route('locations.children.store', $place), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('locations', 1);
    }

    #[DataProvider('kinds')]
    public function test_every_kind_can_be_added_directly_to_a_place(LocationKind $kind, string $label)
    {
        $place = Location::factory()->create();

        $this->actingAs($place->user)
            ->followingRedirects()
            ->post(route('locations.children.store', $place), [
                'kind' => $kind->value,
                'name' => 'Something',
                'description' => 'Baking tins and trays',
            ])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $place->id)
                ->has('children', 1)
                ->where('children.0.name', 'Something')
                ->where('children.0.description', 'Baking tins and trays')
                ->where('children.0.kindLabel', $label)
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Something added.']));

        $child = $place->children()->sole();
        $this->assertSame($kind, $child->kind);
        $this->assertSame($place->user_id, $child->user_id);
    }

    /**
     * @return array<string, array{LocationKind, string}>
     */
    public static function kinds(): array
    {
        return [
            'room' => [LocationKind::Room, 'Room'],
            'furniture group' => [LocationKind::FurnitureGroup, 'Furniture Group'],
            'furniture' => [LocationKind::Furniture, 'Furniture'],
            'shelf' => [LocationKind::Shelf, 'Shelf'],
            'drawer' => [LocationKind::Drawer, 'Drawer'],
            'other' => [LocationKind::Other, 'Other'],
            'box' => [LocationKind::Box, 'Box'],
        ];
    }

    /**
     * @param  list<array{string, string}>  $inside
     */
    #[DataProvider('exampleStructures')]
    public function test_the_example_structures_can_be_added_and_opened_from_top_to_bottom(string $place, array $inside)
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('locations.store'), ['name' => $place])->assertSessionHasNoErrors();
        $location = $user->places()->sole();

        foreach ($inside as [$kind, $name]) {
            $this->post(route('locations.children.store', $location), ['kind' => $kind, 'name' => $name])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('locations.show', $location));

            $child = $location->children()->sole();

            $this->get(route('locations.show', $location))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('children.0.id', $child->id)
                    ->where('children.0.name', $name));

            $location = $child;
        }

        $this->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('path', fn ($path) => $path->pluck('name')->all() === [$place, ...array_column($inside, 1)])
                ->has('children', 0)
                ->has('kinds', 0));
    }

    /**
     * @return array<string, array{string, list<array{string, string}>}>
     */
    public static function exampleStructures(): array
    {
        return [
            'Kitchen down to Box 1' => ['Current Flat', [
                ['room', 'Kitchen'],
                ['furniture_group', 'Top Cupboards'],
                ['furniture', 'Top Cupboard 1'],
                ['shelf', 'Shelf 1'],
                ['box', 'Box 1'],
            ]],
            'Bedroom down to Box 1' => ['Current Flat', [
                ['room', 'Bedroom'],
                ['furniture_group', 'Bedside Tables'],
                ['furniture', 'Bedside Table 2'],
                ['drawer', 'Drawer 1'],
                ['box', 'Box 1'],
            ]],
        ];
    }

    public function test_the_description_can_be_left_empty()
    {
        $place = Location::factory()->create();

        $this->actingAs($place->user)
            ->post(route('locations.children.store', $place), ['kind' => 'box', 'name' => 'Box 1', 'description' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($place->children()->sole()->description);
    }

    public function test_the_longest_name_and_description_are_saved_in_full()
    {
        $place = Location::factory()->create();
        $name = str_repeat('a', 100);
        $description = str_repeat('a', 255);

        $this->actingAs($place->user)
            ->post(route('locations.children.store', $place), ['kind' => 'box', 'name' => $name, 'description' => $description])
            ->assertSessionHasNoErrors();

        $box = $place->children()->sole();
        $this->assertSame($name, $box->name);
        $this->assertSame($description, $box->description);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidLocations')]
    public function test_an_invalid_location_is_explained_and_not_saved(array $input, string $field, string $message)
    {
        $place = Location::factory()->create();

        $this->actingAs($place->user)
            ->from(route('locations.show', $place))
            ->post(route('locations.children.store', $place), $input)
            ->assertRedirect(route('locations.show', $place))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('locations', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidLocations(): array
    {
        return [
            'no kind' => [['name' => 'Box 1'], 'kind', 'Please choose a kind.'],
            'an unknown kind' => [['kind' => 'garage', 'name' => 'Box 1'], 'kind', 'That kind cannot go inside this location.'],
            'no name' => [['kind' => 'box'], 'name', 'Please enter a name.'],
            'a name of 101 characters' => [['kind' => 'box', 'name' => str_repeat('a', 101)], 'name', 'The name cannot be longer than 100 characters.'],
            'a description of 256 characters' => [['kind' => 'box', 'name' => 'Box 1', 'description' => str_repeat('a', 256)], 'description', 'The description cannot be longer than 255 characters.'],
        ];
    }

    #[DataProvider('kindsThatDoNotFit')]
    public function test_a_kind_that_cannot_go_inside_the_location_is_rejected(LocationKind $parentKind, LocationKind $kind)
    {
        $parent = Location::factory()->create();

        if ($parentKind !== LocationKind::Place) {
            $parent = Location::factory()->kind($parentKind)->inside($parent)->create();
        }

        $this->actingAs($parent->user)
            ->post(route('locations.children.store', $parent), ['kind' => $kind->value, 'name' => 'Something'])
            ->assertSessionHasErrors(['kind' => 'That kind cannot go inside this location.']);

        $this->assertSame(0, $parent->children()->count());
    }

    /**
     * @return array<string, array{LocationKind, LocationKind}>
     */
    public static function kindsThatDoNotFit(): array
    {
        return [
            'a place inside a place' => [LocationKind::Place, LocationKind::Place],
            'a room inside a room' => [LocationKind::Room, LocationKind::Room],
            'a room inside furniture' => [LocationKind::Furniture, LocationKind::Room],
            'a furniture group inside furniture' => [LocationKind::Furniture, LocationKind::FurnitureGroup],
            'a drawer inside a shelf' => [LocationKind::Shelf, LocationKind::Drawer],
            'a box inside a box' => [LocationKind::Box, LocationKind::Box],
        ];
    }

    public function test_a_name_already_used_in_the_location_is_rejected_in_any_case()
    {
        $place = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($place)->create(['name' => 'Shelf 1']);
        Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($place->user);

        foreach (['Box 1', 'box 1', 'BOX 1'] as $name) {
            $this->post(route('locations.children.store', $shelf), ['kind' => 'box', 'name' => $name])
                ->assertSessionHasErrors(['name' => 'That name is already used in this location.']);
        }

        $this->assertSame(1, $shelf->children()->count());
    }

    public function test_the_same_name_can_be_used_in_a_different_location()
    {
        $place = Location::factory()->create();
        $shelfOne = Location::factory()->shelf()->inside($place)->create(['name' => 'Shelf 1']);
        $shelfTwo = Location::factory()->shelf()->inside($place)->create(['name' => 'Shelf 2']);
        Location::factory()->box()->inside($shelfOne)->create(['name' => 'Box 1']);

        $this->actingAs($place->user)
            ->post(route('locations.children.store', $shelfTwo), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Box 1', $shelfTwo->children()->sole()->name);
    }

    public function test_two_places_can_each_have_a_room_with_the_same_name_but_one_place_cannot()
    {
        $current = Location::factory()->create(['name' => 'Current Flat']);
        $future = Location::factory()->for($current->user)->create(['name' => 'Future Flat']);
        Location::factory()->room()->inside($current)->create(['name' => 'Kitchen']);

        $this->actingAs($current->user);

        $this->post(route('locations.children.store', $future), ['kind' => 'room', 'name' => 'Kitchen'])
            ->assertSessionHasNoErrors();
        $this->post(route('locations.children.store', $current), ['kind' => 'room', 'name' => 'kitchen'])
            ->assertSessionHasErrors(['name' => 'That name is already used in this location.']);

        $this->assertSame('Kitchen', $future->children()->sole()->name);
        $this->assertSame(1, $current->children()->count());
    }

    public function test_a_name_taken_after_it_was_checked_is_explained_in_the_same_way()
    {
        $place = Location::factory()->create();

        // Another tab adds the same box between the check and the save.
        Location::creating(function (Location $location) use ($place): void {
            Location::withoutEvents(fn () => Location::factory()->box()->inside($place)->create(['name' => $location->name]));
        });

        $this->actingAs($place->user)
            ->post(route('locations.children.store', $place), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertSessionHasErrors(['name' => 'That name is already used in this location.']);

        // The other tab is imitated inside the same transaction, so undoing the
        // failed save undoes its box as well.
        $this->assertSame(0, $place->children()->count());
    }

    public function test_a_kind_that_stopped_fitting_after_it_was_checked_is_explained()
    {
        $place = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($place)->create();

        // Another tab turns the shelf into a box between the check and the save.
        DB::listen(function (QueryExecuted $query) use ($shelf): void {
            if (str_contains($query->sql, 'count(*)') && $shelf->fresh()->kind === LocationKind::Shelf) {
                DB::table('locations')->where('id', $shelf->id)->update(['kind' => 'box']);
            }
        });

        $this->actingAs($place->user)
            ->post(route('locations.children.store', $shelf), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertSessionHasErrors(['kind' => 'That kind no longer fits here. Please choose another.']);

        $this->assertSame(0, $shelf->children()->count());
    }

    public function test_nothing_can_be_added_to_another_users_location()
    {
        $place = Location::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('locations.children.store', $place), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertNotFound();

        $this->assertDatabaseCount('locations', 1);
    }
}
