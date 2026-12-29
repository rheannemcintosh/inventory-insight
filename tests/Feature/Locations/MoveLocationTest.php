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

class MoveLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_move_a_location()
    {
        [$box, $from, $to] = $this->boxAndTwoDrawers();

        $this->patch(route('locations.parent.update', $box), ['parent_id' => $to->id])
            ->assertRedirect(route('login'));

        $this->assertSame($from->id, $box->refresh()->parent_id);
    }

    public function test_another_users_location_cannot_be_moved()
    {
        [$box, $from, $to] = $this->boxAndTwoDrawers();
        $user = User::factory()->create();
        $ownPlace = Location::factory()->for($user)->create();

        $this->actingAs($user);

        $this->patch(route('locations.parent.update', $box), ['parent_id' => $to->id])->assertNotFound();
        $this->patch(route('locations.parent.update', $box), ['parent_id' => $ownPlace->id])->assertNotFound();

        // An invalid move gets the same answer, so it does not show that the
        // location exists.
        $this->patch(route('locations.parent.update', $box))->assertNotFound();

        $this->assertSame($from->id, $box->refresh()->parent_id);
    }

    public function test_a_location_that_does_not_exist_cannot_be_moved()
    {
        $this->actingAs(User::factory()->create())
            ->patch(route('locations.parent.update', 999999), ['parent_id' => 1])
            ->assertNotFound();
    }

    public function test_a_box_can_be_moved_to_another_drawer()
    {
        [$box, $from, $to] = $this->boxAndTwoDrawers();

        $this->actingAs($box->user)
            ->followingRedirects()
            ->patch(route('locations.parent.update', $box), ['parent_id' => $to->id])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $box->id)
                ->where('path', fn ($path) => $path->pluck('name')->all() === ['Current Flat', 'Drawer 2', 'Box 1'])
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Box 1 moved to Drawer 2.']));

        $this->get(route('locations.show', $from))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('children', 0));
        $this->get(route('locations.show', $to))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('children.0.id', $box->id));
    }

    public function test_everything_inside_moves_too_and_keeps_its_details()
    {
        $place = Location::factory()->create();
        $bedroom = Location::factory()->room()->inside($place)->create();
        $study = Location::factory()->room()->inside($place)->create();
        $chest = Location::factory()->furniture()->inside($bedroom)->create(['description' => 'Clothes']);
        $drawer = Location::factory()->drawer()->inside($chest)->create();
        $box = Location::factory()->box()->inside($drawer)->create(['description' => 'Socks']);
        $details = ['kind', 'name', 'description'];
        $before = [$chest->only($details), $drawer->refresh()->getAttributes(), $box->refresh()->getAttributes()];

        $this->actingAs($place->user)
            ->patch(route('locations.parent.update', $chest), ['parent_id' => $study->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $chest));

        $this->assertSame($study->id, $chest->refresh()->parent_id);
        $this->assertEquals($before, [$chest->only($details), $drawer->refresh()->getAttributes(), $box->refresh()->getAttributes()]);

        $this->get(route('locations.show', $study))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tree.0.id', $chest->id)
                ->where('tree.0.children.0.children.0.id', $box->id));
    }

    public function test_a_room_can_be_moved_to_another_place()
    {
        $place = Location::factory()->create();
        $other = Location::factory()->for($place->user)->create();
        $room = Location::factory()->room()->inside($place)->create();

        $this->actingAs($place->user)
            ->patch(route('locations.parent.update', $room), ['parent_id' => $other->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($other->id, $room->refresh()->parent_id);
    }

    public function test_the_choices_are_every_location_it_can_go_inside_with_their_paths_in_tree_order()
    {
        $place = Location::factory()->create(['name' => 'Current Flat']);
        $other = Location::factory()->for($place->user)->create(['name' => 'Office']);
        $room10 = Location::factory()->room()->inside($place)->create(['name' => 'Bedroom 10']);
        $room2 = Location::factory()->room()->inside($place)->create(['name' => 'bedroom 2']);
        $chest = Location::factory()->furniture()->inside($room2)->create(['name' => 'Chest']);
        $drawer = Location::factory()->drawer()->inside($chest)->create(['name' => 'Drawer 1']);
        Location::factory()->box()->inside($drawer)->create(['name' => 'Box 1']);
        $shelf = Location::factory()->shelf()->inside($room10)->create(['name' => 'Shelf']);

        // Another user's locations are never offered.
        Location::factory()->room()->inside(Location::factory()->create())->create();

        // A shelf cannot go inside a drawer or a box, and is already in Bedroom 10.
        $this->assertDestinations($shelf, [
            [$place->id, ['Current Flat']],
            [$room2->id, ['Current Flat', 'bedroom 2']],
            [$chest->id, ['Current Flat', 'bedroom 2', 'Chest']],
            [$other->id, ['Office']],
        ]);

        $this->assertDestinations($room2, [[$other->id, ['Office']]]);
        $this->assertDestinations($place, []);
    }

    public function test_there_are_no_choices_for_a_room_when_there_is_only_one_place()
    {
        $room = Location::factory()->room()->inside(Location::factory()->create())->create();

        $this->assertDestinations($room, []);
    }

    public function test_the_choices_are_only_worked_out_when_asked_for()
    {
        [$box] = $this->boxAndTwoDrawers();

        $this->actingAs($box->user)
            ->get(route('locations.show', $box))
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('destinations'));
    }

    public function test_the_choices_need_one_query_however_many_there_are()
    {
        [$box] = $this->boxAndTwoDrawers();
        Location::factory()->count(5)->shelf()->inside($box->parent->parent)->create();

        DB::enableQueryLog();
        $box->possibleParents()->each(fn (Location $parent) => $parent->path());

        $this->assertCount(1, DB::getQueryLog());
    }

    /**
     * Every kind is tried in every other, so that what is offered is also what
     * is saved.
     */
    public function test_only_the_choices_offered_are_accepted()
    {
        $place = Location::factory()->create();
        $parents = collect(LocationKind::cases())
            ->reject(LocationKind::Place)
            ->map(fn (LocationKind $kind) => Location::factory()->kind($kind)->inside($place)->create());
        $start = Location::factory()->for($place->user)->create();

        $this->actingAs($place->user);

        foreach (LocationKind::cases() as $kind) {
            if ($kind === LocationKind::Place) {
                continue;
            }

            $location = Location::factory()->kind($kind)->inside($start)->create();
            $offered = $location->possibleParents()->pluck('id');

            foreach ($parents as $parent) {
                $location->refresh()->parent()->associate($start)->save();
                $response = $this->patch(route('locations.parent.update', $location), ['parent_id' => $parent->id]);

                if ($offered->contains($parent->id)) {
                    $response->assertSessionHasNoErrors();
                    $this->assertSame($parent->id, $location->refresh()->parent_id);
                } else {
                    $response->assertSessionHasErrors(['parent_id' => 'It cannot go inside that location. Please choose another.']);
                    $this->assertSame($start->id, $location->refresh()->parent_id);
                }
            }
        }
    }

    public function test_a_place_cannot_be_moved()
    {
        $place = Location::factory()->create();
        $other = Location::factory()->for($place->user)->create();

        $this->actingAs($place->user)
            ->patch(route('locations.parent.update', $place), ['parent_id' => $other->id])
            ->assertSessionHasErrors('parent_id');

        $this->assertNull($place->refresh()->parent_id);
    }

    public function test_a_location_cannot_be_moved_into_itself_or_something_inside_it()
    {
        $place = Location::factory()->create();
        $chest = Location::factory()->furniture()->inside($place)->create();
        $drawer = Location::factory()->drawer()->inside($chest)->create();

        $this->actingAs($place->user);

        foreach ([$chest, $drawer] as $parent) {
            $this->patch(route('locations.parent.update', $chest), ['parent_id' => $parent->id])
                ->assertSessionHasErrors('parent_id');
        }

        $this->assertSame($place->id, $chest->refresh()->parent_id);
    }

    public function test_a_name_already_used_there_is_explained()
    {
        [$box, $from, $to] = $this->boxAndTwoDrawers();
        Location::factory()->box()->inside($to)->create(['name' => 'box 1']);

        $this->assertMoveIsRefused($box, $to->id, 'That name is already used in that location.');
        $this->assertSame($from->id, $box->refresh()->parent_id);
    }

    #[DataProvider('invalidChoices')]
    public function test_a_missing_or_malformed_choice_is_explained(mixed $choice, string $message)
    {
        [$box] = $this->boxAndTwoDrawers();

        $this->assertMoveIsRefused($box, $choice, $message);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidChoices(): array
    {
        return [
            'nothing chosen' => ['', 'Please choose where to move it to.'],
            'not a number' => ['drawer', 'Please choose where to move it to again.'],
            'a list' => [['1'], 'Please choose where to move it to again.'],
            'a number too big for the database' => ['99999999999999999999', 'Please choose where to move it to again.'],
        ];
    }

    public function test_the_location_it_is_already_in_is_refused()
    {
        [$box, $from] = $this->boxAndTwoDrawers();

        $this->assertMoveIsRefused($box, $from->id, 'It is already in that location.');
    }

    public function test_a_deleted_location_and_another_users_get_the_same_answer()
    {
        [$box, , $to] = $this->boxAndTwoDrawers();
        $to->delete();
        $anotherUsers = Location::factory()->create();
        $message = 'That location can\'t be found. It may have been deleted. Please choose another.';

        $this->assertMoveIsRefused($box, $to->id, $message);
        $this->assertMoveIsRefused($box, $anotherUsers->id, $message);
    }

    /**
     * @param  callable(Location): mixed  $change
     */
    #[DataProvider('changesInAnotherTab')]
    public function test_a_change_made_after_it_was_checked_is_explained_in_the_same_way(callable $change, string $message)
    {
        [$box, , $to] = $this->boxAndTwoDrawers();

        // Another tab makes its change between the check and the save. This runs
        // before the model checks the placement for itself.
        $changed = false;
        DB::connection()->beforeStartingTransaction(function () use (&$changed, $change, $to): void {
            if (! $changed) {
                $changed = true;
                $change($to);
            }
        });

        $this->assertMoveIsRefused($box, $to->id, $message);
        $this->assertTrue($changed);
    }

    /**
     * @return array<string, array{callable(Location): mixed, string}>
     */
    public static function changesInAnotherTab(): array
    {
        return [
            'deleted' => [
                fn (Location $to) => Location::query()->whereKey($to->id)->delete(),
                'That location can\'t be found. It may have been deleted. Please choose another.',
            ],
            'changed to a box' => [
                fn (Location $to) => Location::query()->whereKey($to->id)->update(['kind' => LocationKind::Box]),
                'It cannot go inside that location. Please choose another.',
            ],
            'given a box with the same name' => [
                fn (Location $to) => Location::withoutEvents(fn () => Location::factory()->box()->inside($to)->create(['name' => 'Box 1'])),
                'That name is already used in that location.',
            ],
        ];
    }

    /**
     * Box 1 in Drawer 1, with a Drawer 2 beside it.
     *
     * @return array{Location, Location, Location}
     */
    private function boxAndTwoDrawers(): array
    {
        $place = Location::factory()->create(['name' => 'Current Flat']);
        $from = Location::factory()->drawer()->inside($place)->create(['name' => 'Drawer 1']);
        $to = Location::factory()->drawer()->inside($place)->create(['name' => 'Drawer 2']);

        return [Location::factory()->box()->inside($from)->create(['name' => 'Box 1']), $from, $to];
    }

    private function assertMoveIsRefused(Location $location, mixed $choice, string $message): void
    {
        $before = $location->refresh()->getAttributes();

        $this->actingAs($location->user)
            ->from(route('locations.show', $location))
            ->patch(route('locations.parent.update', $location), ['parent_id' => $choice])
            ->assertRedirect(route('locations.show', $location))
            ->assertSessionHasErrors(['parent_id' => $message]);

        $this->assertSame($before, $location->refresh()->getAttributes());
    }

    /**
     * @param  list<array{int, list<string>}>  $expected
     */
    private function assertDestinations(Location $location, array $expected): void
    {
        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->reloadOnly('destinations', fn (AssertableInertia $reload) => $reload
                    ->where('destinations', array_map(
                        fn (array $destination): array => ['id' => $destination[0], 'path' => $destination[1]],
                        $expected,
                    ))));
    }
}
