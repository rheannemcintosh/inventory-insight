<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EditLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_edit_a_location()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);

        $this->patch(route('locations.update', $room), ['name' => 'Bathroom'])
            ->assertRedirect(route('login'));

        $this->assertSame('Kitchen', $room->refresh()->name);
    }

    public function test_another_users_location_cannot_be_edited()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);
        $box = Location::factory()->box()->inside($room)->create(['name' => 'Box 1']);

        $this->actingAs(User::factory()->create());

        $this->patch(route('locations.update', $room), ['name' => 'Changed'])->assertNotFound();
        $this->patch(route('locations.update', $box), ['kind' => 'shelf', 'name' => 'Changed'])->assertNotFound();

        // An invalid change gets the same answer, so it does not show that the
        // location exists.
        $this->patch(route('locations.update', $room), ['name' => ''])->assertNotFound();

        $this->assertSame('Kitchen', $room->refresh()->name);
        $this->assertSame('Box 1', $box->refresh()->name);
        $this->assertSame(LocationKind::Box, $box->kind);
    }

    public function test_the_page_has_the_current_details_ready_to_change()
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1', 'description' => 'Baking tins']);

        $this->actingAs($room->user)
            ->get(route('locations.show', $shelf))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('location.name', 'Shelf 1')
                ->where('location.description', 'Baking tins')
                ->where('edit.kind', 'shelf'));
    }

    public function test_a_new_name_is_shown_everywhere_and_everything_inside_stays_where_it_was()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($room->user);

        $this->followingRedirects()
            ->patch(route('locations.update', $shelf), ['kind' => 'shelf', 'name' => 'Top Shelf'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $shelf->id)
                ->where('location.name', 'Top Shelf')
                ->where('children.0.id', $box->id)
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Top Shelf updated.']));

        $this->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('children.0.name', 'Top Shelf'));

        $this->get(route('locations.show', $box))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('path', fn ($path) => $path->pluck('name')->all() === ['Kitchen', 'Top Shelf', 'Box 1']));

        $this->assertSame($room->id, $shelf->refresh()->parent_id);
        $this->assertSame($shelf->id, $box->refresh()->parent_id);
    }

    public function test_a_rooms_new_name_is_shown_on_the_locations_page_and_in_the_path_of_everything_inside_it()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($room->user)
            ->patch(route('locations.update', $room), ['name' => 'Utility Room'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $room));

        $this->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rooms.0.name', 'Utility Room'));

        $this->get(route('locations.show', $box))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('path', fn ($path) => $path->pluck('name')->all() === ['Utility Room', 'Shelf 1', 'Box 1']));
    }

    #[DataProvider('descriptionChanges')]
    public function test_the_description_can_be_added_changed_or_cleared(?string $before, string $sent, ?string $after)
    {
        $room = Location::factory()->create(['name' => 'Kitchen', 'description' => $before]);

        $this->actingAs($room->user)
            ->followingRedirects()
            ->patch(route('locations.update', $room), ['name' => 'Kitchen', 'description' => $sent])
            ->assertInertia(fn (AssertableInertia $page) => $page->where('location.description', $after));

        $this->assertSame($after, $room->refresh()->description);
    }

    /**
     * @return array<string, array{string|null, string, string|null}>
     */
    public static function descriptionChanges(): array
    {
        return [
            'added' => [null, 'Food', 'Food'],
            'changed' => ['Food', 'Crockery', 'Crockery'],
            'cleared' => ['Food', '', null],
        ];
    }

    public function test_a_shelf_can_be_changed_to_a_drawer()
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create();

        $this->actingAs($room->user)
            ->followingRedirects()
            ->patch(route('locations.update', $shelf), ['kind' => 'drawer', 'name' => 'Shelf 1'])
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('location.kindLabel', 'Drawer')
                ->where('edit.kind', 'drawer')
                ->where('children.0.id', $box->id));

        $this->assertSame(LocationKind::Drawer, $shelf->refresh()->kind);
    }

    /**
     * @param  list<LocationKind>  $inside
     * @param  list<string>  $offered
     */
    #[DataProvider('offeredKinds')]
    public function test_only_kinds_that_fit_the_location_it_is_in_and_what_is_inside_it_are_offered_and_accepted(
        LocationKind $parentKind,
        LocationKind $kind,
        array $inside,
        array $offered,
    ) {
        $parent = Location::factory()->create();

        if ($parentKind !== LocationKind::Room) {
            $parent = Location::factory()->kind($parentKind)->inside($parent)->create();
        }

        $location = Location::factory()->kind($kind)->inside($parent)->create(['name' => 'Something']);

        foreach ($inside as $kindInside) {
            Location::factory()->kind($kindInside)->inside($location)->create();
        }

        $this->actingAs($parent->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('edit.kinds', fn ($kinds) => $kinds->pluck('value')->all() === $offered));

        // Every kind is tried, so that what is offered is also what is saved.
        foreach (LocationKind::cases() as $newKind) {
            $response = $this->patch(route('locations.update', $location), ['kind' => $newKind->value, 'name' => 'Something']);

            if (in_array($newKind->value, $offered, true)) {
                $response->assertSessionHasNoErrors();
                $this->assertSame($newKind, $location->refresh()->kind);
            } else {
                $before = $location->refresh()->kind;
                $response->assertSessionHasErrors('kind');
                $this->assertNotSame($newKind, $before);
            }
        }
    }

    /**
     * @return array<string, array{LocationKind, LocationKind, list<LocationKind>, list<string>}>
     */
    public static function offeredKinds(): array
    {
        return [
            'in a room with nothing inside' => [
                LocationKind::Room, LocationKind::Shelf, [],
                ['furniture_group', 'furniture', 'shelf', 'drawer', 'other', 'box'],
            ],
            'in a room with a box inside' => [
                LocationKind::Room, LocationKind::Shelf, [LocationKind::Box],
                ['furniture_group', 'furniture', 'shelf', 'drawer', 'other'],
            ],
            'in a room with a box and a shelf inside' => [
                LocationKind::Room, LocationKind::Furniture, [LocationKind::Box, LocationKind::Shelf],
                ['furniture_group', 'furniture'],
            ],
            'in furniture with a box inside' => [
                LocationKind::Furniture, LocationKind::Shelf, [LocationKind::Box],
                ['shelf', 'drawer', 'other'],
            ],
            'in a shelf' => [LocationKind::Shelf, LocationKind::Box, [], ['box']],
        ];
    }

    public function test_a_kind_that_does_not_fit_is_explained()
    {
        $room = Location::factory()->create();
        $furniture = Location::factory()->furniture()->inside($room)->create();
        $shelf = Location::factory()->shelf()->inside($furniture)->create(['name' => 'Shelf 1']);
        Location::factory()->box()->inside($shelf)->create();

        $this->actingAs($room->user);

        $this->patch(route('locations.update', $shelf), ['kind' => 'furniture', 'name' => 'Changed'])
            ->assertSessionHasErrors(['kind' => 'That kind cannot go where this location is.']);

        $this->patch(route('locations.update', $shelf), ['kind' => 'box', 'name' => 'Changed'])
            ->assertSessionHasErrors(['kind' => 'That kind cannot hold what is already inside this location.']);

        $this->assertSame(LocationKind::Shelf, $shelf->refresh()->kind);
        $this->assertSame('Shelf 1', $shelf->name);
    }

    public function test_a_room_is_offered_no_kinds_and_stays_a_room_when_one_is_sent()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);

        $this->actingAs($room->user)
            ->get(route('locations.show', $room))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('location.kindLabel', 'Room')
                ->has('edit.kinds', 0));

        $this->patch(route('locations.update', $room), ['kind' => 'box', 'name' => 'Utility Room'])
            ->assertSessionHasNoErrors();

        $this->assertSame(LocationKind::Room, $room->refresh()->kind);
        $this->assertSame('Utility Room', $room->name);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidChanges')]
    public function test_an_invalid_change_is_explained_and_the_location_stays_as_it_was(array $input, string $field, string $message)
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1', 'description' => 'Baking tins']);
        Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 2']);
        $before = $shelf->refresh()->getAttributes();

        $this->actingAs($room->user)
            ->from(route('locations.show', $shelf))
            ->patch(route('locations.update', $shelf), $input)
            ->assertRedirect(route('locations.show', $shelf))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame($before, $shelf->refresh()->getAttributes());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'no kind' => [['name' => 'Changed'], 'kind', 'Please choose a kind.'],
            'an unknown kind' => [['kind' => 'garage', 'name' => 'Changed'], 'kind', 'That kind cannot go where this location is.'],
            'no name' => [['kind' => 'drawer', 'name' => ''], 'name', 'Please enter a name.'],
            'a name of 101 characters' => [['kind' => 'drawer', 'name' => str_repeat('a', 101)], 'name', 'The name cannot be longer than 100 characters.'],
            'a name already used in the same place' => [['kind' => 'drawer', 'name' => 'shelf 2'], 'name', 'That name is already used in this location.'],
            'a description of 256 characters' => [['kind' => 'drawer', 'name' => 'Changed', 'description' => str_repeat('a', 256)], 'description', 'The description cannot be longer than 255 characters.'],
        ];
    }

    public function test_a_room_cannot_take_the_name_of_another_room()
    {
        $room = Location::factory()->create(['name' => 'Kitchen']);
        Location::factory()->for($room->user)->create(['name' => 'Bedroom']);

        $this->actingAs($room->user)
            ->patch(route('locations.update', $room), ['name' => 'bedroom'])
            ->assertSessionHasErrors(['name' => 'You already have a room with that name.']);

        $this->assertSame('Kitchen', $room->refresh()->name);
    }

    public function test_a_name_used_somewhere_else_can_be_taken()
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create();
        Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->actingAs($room->user)
            ->patch(route('locations.update', $shelf), ['kind' => 'shelf', 'name' => 'Box 1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Box 1', $shelf->refresh()->name);
    }

    public function test_only_the_case_of_a_name_can_be_changed()
    {
        $room = Location::factory()->create(['name' => 'kitchen']);
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'shelf 1']);

        $this->actingAs($room->user);

        $this->patch(route('locations.update', $room), ['name' => 'Kitchen'])->assertSessionHasNoErrors();
        $this->patch(route('locations.update', $shelf), ['kind' => 'shelf', 'name' => 'Shelf 1'])->assertSessionHasNoErrors();

        $this->assertSame('Kitchen', $room->refresh()->name);
        $this->assertSame('Shelf 1', $shelf->refresh()->name);
    }

    public function test_saving_with_nothing_changed_changes_nothing()
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1', 'description' => 'Baking tins']);
        $before = $shelf->refresh()->getAttributes();

        $this->actingAs($room->user)
            ->patch(route('locations.update', $shelf), ['kind' => 'shelf', 'name' => 'Shelf 1', 'description' => 'Baking tins'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $shelf));

        $this->assertSame($before, $shelf->refresh()->getAttributes());
    }

    public function test_a_name_taken_after_it_was_checked_is_explained_in_the_same_way()
    {
        $room = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($room)->create(['name' => 'Shelf 1']);

        // Another tab adds a location with the name between the check and the save.
        Location::updating(function (Location $location) use ($room): void {
            Location::withoutEvents(fn () => Location::factory()->box()->inside($room)->create(['name' => $location->name]));
        });

        $this->actingAs($room->user)
            ->patch(route('locations.update', $shelf), ['kind' => 'shelf', 'name' => 'Shelf 2'])
            ->assertSessionHasErrors(['name' => 'That name is already used in this location.']);

        $this->assertSame('Shelf 1', $shelf->refresh()->name);
    }
}
