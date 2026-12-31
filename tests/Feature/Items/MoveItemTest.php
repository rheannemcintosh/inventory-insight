<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
use App\Exceptions\InvalidLocationPlacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class MoveItemTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND = 'That location can\'t be found. It may have been deleted. Please choose another.';

    private const NAME_TAKEN = 'There is already an item with that name in that location.';

    public function test_guests_cannot_move_an_item()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();

        $this->patch(route('items.location.update', $item), ['location_id' => $to->id])
            ->assertRedirect(route('login'));

        $this->assertSame($from->id, $item->refresh()->location_id);
    }

    public function test_an_item_can_be_moved_and_the_location_it_was_in_is_shown()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();

        $this->actingAs($from->user)
            ->followingRedirects()
            ->patch(route('items.location.update', $item), ['location_id' => $to->id])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $from->id)
                ->has('items', 0)
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Passata moved to Bottom Cupboards.']));

        $this->get(route('locations.show', $to))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 1)
                ->where('items.0.id', $item->id));
    }

    public function test_an_item_can_be_moved_to_another_place()
    {
        [$item, $from] = $this->itemAndTwoCupboards();
        $office = Location::factory()->for($from->user)->create();

        $this->actingAs($from->user)
            ->patch(route('items.location.update', $item), ['location_id' => $office->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $from));

        $this->assertSame($office->id, $item->refresh()->location_id);
    }

    public function test_a_moved_item_keeps_its_details()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();
        $details = ['name', 'quantity', 'use', 'accurate_on', 'created_at'];
        $before = $item->refresh()->only($details);

        $this->travel(3)->days();
        $this->actingAs($from->user)
            ->patch(route('items.location.update', $item), ['location_id' => $to->id])
            ->assertSessionHasNoErrors();

        $this->assertEquals($before, $item->refresh()->only($details));
        $this->get(route('locations.show', $to))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0', [
                    'id' => $item->id,
                    'name' => 'Passata',
                    'quantity' => 3,
                    'use' => 'use_up',
                    'useLabel' => 'Use Up',
                    'accurateOn' => '2026-12-23',
                ]));
    }

    public function test_the_choices_are_all_of_the_users_other_locations_with_their_paths_in_tree_order()
    {
        $place = Location::factory()->create(['name' => 'Current Flat']);
        $office = Location::factory()->for($place->user)->create(['name' => 'Office']);
        $room10 = Location::factory()->room()->inside($place)->create(['name' => 'Bedroom 10']);
        $room2 = Location::factory()->room()->inside($place)->create(['name' => 'bedroom 2']);
        $drawer = Location::factory()->drawer()->inside($room2)->create(['name' => 'Drawer 1']);
        $box = Location::factory()->box()->inside($drawer)->create(['name' => 'Box 1']);

        // Another user's locations are never offered.
        Location::factory()->room()->inside(Location::factory()->create())->create();

        // Even a box, which can have no locations inside it, can have items.
        $this->assertDestinations($room2, [
            [$place->id, ['Current Flat']],
            [$drawer->id, ['Current Flat', 'bedroom 2', 'Drawer 1']],
            [$box->id, ['Current Flat', 'bedroom 2', 'Drawer 1', 'Box 1']],
            [$room10->id, ['Current Flat', 'Bedroom 10']],
            [$office->id, ['Office']],
        ]);
    }

    public function test_there_are_no_choices_when_there_is_only_one_location()
    {
        $this->assertDestinations(Location::factory()->create(), []);
    }

    public function test_the_choices_are_only_worked_out_when_asked_for()
    {
        [, $from] = $this->itemAndTwoCupboards();

        $this->actingAs($from->user)
            ->get(route('locations.show', $from))
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('itemDestinations'));
    }

    public function test_the_choices_need_one_query_however_many_there_are()
    {
        [, $from] = $this->itemAndTwoCupboards();
        Location::factory()->count(5)->box()->inside($from)->create();

        DB::enableQueryLog();
        $from->possibleItemDestinations()->each(fn (Location $location) => $location->path());

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_a_name_already_used_there_is_explained_and_neither_item_changes()
    {
        [$item, , $to] = $this->itemAndTwoCupboards();
        $other = Item::factory()->for($to)->create(['name' => 'passata', 'quantity' => 5]);

        $this->assertMoveIsRefused($item, $to->id, self::NAME_TAKEN);
        $this->assertSame(5, $other->refresh()->quantity);
    }

    #[DataProvider('invalidChoices')]
    public function test_a_missing_or_malformed_choice_is_explained(mixed $choice, string $message)
    {
        [$item] = $this->itemAndTwoCupboards();

        $this->assertMoveIsRefused($item, $choice, $message);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidChoices(): array
    {
        return [
            'nothing chosen' => ['', 'Please choose where to move it to.'],
            'not a number' => ['cupboard', 'Please choose where to move it to again.'],
            'a list' => [['1'], 'Please choose where to move it to again.'],
            'a number too big for the database' => ['99999999999999999999', 'Please choose where to move it to again.'],
        ];
    }

    public function test_the_location_it_is_already_in_is_refused()
    {
        [$item, $from] = $this->itemAndTwoCupboards();

        $this->assertMoveIsRefused($item, $from->id, 'It is already in that location.');
    }

    public function test_a_deleted_location_and_another_users_get_the_same_answer()
    {
        [$item, , $to] = $this->itemAndTwoCupboards();
        $to->delete();

        $this->assertMoveIsRefused($item, $to->id, self::NOT_FOUND);
        $this->assertMoveIsRefused($item, Location::factory()->create()->id, self::NOT_FOUND);
    }

    /**
     * @param  callable(Location): mixed  $change
     */
    #[DataProvider('changesInAnotherTab')]
    public function test_a_change_made_after_it_was_checked_is_explained_in_the_same_way(callable $change, string $message)
    {
        [$item, , $to] = $this->itemAndTwoCupboards();
        $this->beforeSaving(fn () => $change($to));

        $this->assertMoveIsRefused($item, $to->id, $message);
    }

    /**
     * @return array<string, array{callable(Location): mixed, string}>
     */
    public static function changesInAnotherTab(): array
    {
        return [
            'deleted' => [
                fn (Location $to) => DB::table('locations')->delete($to->id),
                self::NOT_FOUND,
            ],
            'given an item with the same name' => [
                fn (Location $to) => Item::withoutEvents(fn () => Item::factory()->for($to)->create(['name' => 'Passata'])),
                self::NAME_TAKEN,
            ],
        ];
    }

    public function test_an_item_deleted_in_another_tab_cannot_be_found()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();
        $item->delete();

        $this->actingAs($from->user)
            ->patch(route('items.location.update', $item), ['location_id' => $to->id])
            ->assertNotFound();
    }

    public function test_an_item_deleted_after_it_was_checked_cannot_be_found()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();
        $entries = Activity::query()->count();
        $this->beforeSaving(fn () => DB::table('items')->delete($item->id));

        $this->actingAs($from->user)
            ->patch(route('items.location.update', $item), ['location_id' => $to->id])
            ->assertNotFound();

        $this->assertDatabaseEmpty('items');
        $this->assertDatabaseCount('activity_log', $entries);
    }

    public function test_another_users_item_cannot_be_moved()
    {
        [$item, $from, $to] = $this->itemAndTwoCupboards();
        $user = User::factory()->create();
        $ownPlace = Location::factory()->for($user)->create();

        $this->actingAs($user);

        $this->patch(route('items.location.update', $item), ['location_id' => $to->id])->assertNotFound();
        $this->patch(route('items.location.update', $item), ['location_id' => $ownPlace->id])->assertNotFound();

        // An invalid move gets the same answer, so it does not show that the
        // item exists.
        $this->patch(route('items.location.update', $item))->assertNotFound();

        $this->assertSame($from->id, $item->refresh()->location_id);
    }

    public function test_nobody_can_tell_that_another_users_item_exists_by_moving_it()
    {
        config(['app.debug' => false]);
        [$item] = $this->itemAndTwoCupboards();
        $this->actingAs(User::factory()->create());

        $anothers = $this->patchJson(route('items.location.update', $item))->assertNotFound();
        $unused = $this->patchJson(route('items.location.update', $item->id + 1))->assertNotFound();

        $this->assertSame($anothers->getContent(), $unused->getContent());
    }

    public function test_the_model_does_not_let_an_item_move_to_another_user()
    {
        [$item, $from] = $this->itemAndTwoCupboards();

        try {
            $item->location()->associate(Location::factory()->create())->save();
            $this->fail('The item was moved to another user.');
        } catch (InvalidLocationPlacement) {
            $this->assertSame($from->id, $item->refresh()->location_id);
        }
    }

    /**
     * Passata in the top cupboards, with the bottom cupboards beside them.
     *
     * @return array{Item, Location, Location}
     */
    private function itemAndTwoCupboards(): array
    {
        $place = Location::factory()->create(['name' => 'Current Flat']);
        $from = Location::factory()->furniture()->inside($place)->create(['name' => 'Top Cupboards']);
        $to = Location::factory()->furniture()->inside($place)->create(['name' => 'Bottom Cupboards']);
        $item = Item::factory()->for($from)->create([
            'name' => 'Passata',
            'quantity' => 3,
            'use' => ItemUse::UseUp,
            'accurate_on' => '2026-12-23',
        ]);

        return [$item, $from, $to];
    }

    /**
     * Another tab makes its change between the check and the save.
     *
     * @param  callable(): mixed  $change
     */
    private function beforeSaving(callable $change): void
    {
        $changed = false;
        DB::connection()->beforeStartingTransaction(function () use (&$changed, $change): void {
            if (! $changed) {
                $changed = true;
                $change();
            }
        });
        $this->beforeApplicationDestroyed(function () use (&$changed): void {
            $this->assertTrue($changed);
        });
    }

    private function assertMoveIsRefused(Item $item, mixed $choice, string $message): void
    {
        $before = $item->refresh()->getAttributes();
        $page = route('locations.show', $item->location_id);

        $this->actingAs($item->location->user)
            ->from($page)
            ->patch(route('items.location.update', $item), ['location_id' => $choice])
            ->assertRedirect($page)
            ->assertSessionHasErrors(['location_id' => $message]);

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    /**
     * @param  list<array{int, list<string>}>  $expected
     */
    private function assertDestinations(Location $location, array $expected): void
    {
        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->reloadOnly('itemDestinations', fn (AssertableInertia $reload) => $reload
                    ->where('itemDestinations', array_map(
                        fn (array $destination): array => ['id' => $destination[0], 'path' => $destination[1]],
                        $expected,
                    ))));
    }
}
