<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DeleteItemTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND_TOAST = [
        'type' => 'error',
        'message' => 'That item can\'t be found. It may have already been moved or deleted.',
    ];

    public function test_guests_cannot_delete_an_item()
    {
        $item = Item::factory()->create();

        $this->delete($this->addressOf($item))->assertRedirect(route('login'));

        $this->assertModelExists($item);
    }

    public function test_a_deleted_item_is_gone_from_its_location_and_the_rest_are_unchanged()
    {
        $item = Item::factory()->create(['name' => 'Passata']);
        $location = $item->location;
        $other = Item::factory()->for($location)->create(['name' => 'Scissors']);
        $box = Location::factory()->box()->inside($location)->create();
        $inBox = Item::factory()->for($box)->create(['name' => 'Passata']);
        $before = [$other->refresh()->getAttributes(), $inBox->refresh()->getAttributes()];

        $this->actingAs($location->user)
            ->followingRedirects()
            ->delete($this->addressOf($item))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $location->id)
                ->has('items', 1)
                ->where('items.0.id', $other->id)
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Passata deleted.']));

        $this->assertModelMissing($item);
        $this->assertSame($before, [$other->refresh()->getAttributes(), $inBox->refresh()->getAttributes()]);
    }

    public function test_an_item_already_deleted_in_another_tab_cannot_be_found()
    {
        $item = Item::factory()->create();
        $item->delete();

        $this->assertNotFoundOn(route('locations.show', $item->location), $item->location->user, $this->addressOf($item));
    }

    public function test_an_item_moved_in_another_tab_cannot_be_found_and_is_not_deleted()
    {
        $item = Item::factory()->create();
        $location = $item->location;
        $address = $this->addressOf($item);
        $item->location()->associate(Location::factory()->for($location->user)->create())->save();

        $this->assertNotFoundOn(route('locations.show', $location), $location->user, $address);
        $this->assertModelExists($item);
    }

    public function test_an_item_deleted_with_its_location_shows_the_locations_page()
    {
        $item = Item::factory()->create();
        $user = $item->location->user;
        $item->location->delete();

        $this->assertNotFoundOn(route('locations.index'), $user, $this->addressOf($item));
    }

    /**
     * @param  list<string>  $tables
     */
    #[DataProvider('deletionsInAnotherTab')]
    public function test_a_deletion_in_another_tab_after_it_was_found_gets_the_same_answer(array $tables, bool $locationRemains)
    {
        $item = Item::factory()->create();
        $location = $item->location;
        $entries = Activity::query()->count();

        // This runs before the model checks that the item is still there.
        $deleted = false;
        DB::connection()->beforeStartingTransaction(function () use (&$deleted, $tables): void {
            if (! $deleted) {
                $deleted = true;
                array_map(fn (string $table): int => DB::table($table)->delete(), $tables);
            }
        });

        $this->assertNotFoundOn(
            $locationRemains ? route('locations.show', $location) : route('locations.index'),
            $location->user,
            $this->addressOf($item),
        );
        $this->assertTrue($deleted);
        $this->assertDatabaseCount('activity_log', $entries);
    }

    /**
     * @return array<string, array{list<string>, bool}>
     */
    public static function deletionsInAnotherTab(): array
    {
        return [
            'the item' => [['items'], true],
            'its location too' => [['items', 'locations'], false],
        ];
    }

    public function test_another_users_item_cannot_be_deleted_and_looks_like_one_that_does_not_exist()
    {
        $item = Item::factory()->create();
        $ownPlace = Location::factory()->create();
        $user = $ownPlace->user;

        // In its own location, and as if it was in one of this user's.
        $this->assertNotFoundOn(route('locations.index'), $user, $this->addressOf($item));
        $this->assertNotFoundOn(route('locations.show', $ownPlace), $user, route('locations.items.destroy', [$ownPlace, $item]));

        // The same answers as for ids that are not in use.
        $this->assertNotFoundOn(route('locations.index'), $user, route('locations.items.destroy', [999999, 999999]));
        $this->assertNotFoundOn(route('locations.show', $ownPlace), $user, route('locations.items.destroy', [$ownPlace, 999999]));

        $this->assertModelExists($item);
    }

    public function test_a_deleted_item_is_gone_from_the_tree()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();
        $item = Item::factory()->for($box)->create();
        $this->actingAs($place->user);

        $tree = fn (int $items) => $this->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('tree.0.items', $items));

        $tree(1);
        $this->delete($this->addressOf($item));
        $tree(0);
    }

    private function addressOf(Item $item): string
    {
        return route('locations.items.destroy', [$item->location_id, $item]);
    }

    private function assertNotFoundOn(string $page, User $user, string $address): void
    {
        $this->actingAs($user)
            ->delete($address)
            ->assertRedirect($page)
            ->assertInertiaFlash('toast', self::NOT_FOUND_TOAST);
    }
}
