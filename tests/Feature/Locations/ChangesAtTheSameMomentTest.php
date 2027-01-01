<?php

namespace Tests\Feature\Locations;

use App\Models\Item;
use App\Models\Location;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A test has only one connection, so it cannot have two requests wait for each
 * other. These check what stops them from clashing instead: every change locks
 * the user before any location or item, and only then reads what is there.
 */
class ChangesAtTheSameMomentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  Closure(Location, Location, Item): mixed  $change
     */
    #[DataProvider('changes')]
    public function test_every_change_locks_the_user_before_any_location_or_item(Closure $change)
    {
        $place = Location::factory()->create();
        $from = Location::factory()->furniture()->inside($place)->create();
        $to = Location::factory()->furniture()->inside($place)->create();
        $box = Location::factory()->box()->inside($from)->create();
        $item = Item::factory()->for($box)->create();

        DB::enableQueryLog();
        $change($box, $to, $item);

        $locks = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $query): bool => str_contains($query, 'updlock'),
        ));
        $this->assertNotEmpty($locks);
        $this->assertStringContainsString('from [users]', $locks[0]);
    }

    /**
     * @return array<string, array{Closure(Location, Location, Item): mixed}>
     */
    public static function changes(): array
    {
        return [
            'adding a location' => [fn (Location $box, Location $to) => Location::factory()->box()->inside($to)->create()],
            'editing a location' => [fn (Location $box) => $box->update(['name' => 'Renamed'])],
            'moving a location' => [fn (Location $box, Location $to) => $box->parent()->associate($to)->save()],
            'deleting a location' => [fn (Location $box) => $box->parent->delete()],
            'adding an item' => [fn (Location $box) => Item::factory()->for($box)->create()],
            'editing an item' => [fn (Location $box, Location $to, Item $item) => $item->update(['name' => 'Renamed'])],
            'moving an item' => [fn (Location $box, Location $to, Item $item) => $item->location()->associate($to)->save()],
            'deleting an item' => [fn (Location $box, Location $to, Item $item) => $item->delete()],
            'deleting a user' => [fn (Location $box) => $box->user->delete()],
        ];
    }

    public function test_a_location_moved_out_just_before_its_parent_is_deleted_is_kept()
    {
        $place = Location::factory()->create();
        $from = Location::factory()->furniture()->inside($place)->create();
        $to = Location::factory()->furniture()->inside($place)->create();
        $left = Location::factory()->box()->inside($from)->create();
        $moved = Location::factory()->box()->inside($from)->create();
        $item = Item::factory()->for($moved)->create();
        $done = false;

        // Another tab's move finishes while the deletion waits for the user.
        DB::listen(function (QueryExecuted $query) use ($moved, $to, &$done): void {
            if (! $done && str_contains($query->sql, 'from [users]') && str_contains($query->sql, 'updlock')) {
                $done = true;
                DB::table('locations')->where('id', $moved->id)->update(['parent_id' => $to->id]);
            }
        });

        $from->delete();

        $this->assertTrue($done);
        $this->assertModelMissing($from);
        $this->assertModelMissing($left);
        $this->assertModelExists($item);
        $this->assertTrue($moved->refresh()->parent->is($to));
    }

    public function test_moving_a_location_that_was_deleted_just_before_says_it_is_gone()
    {
        $place = Location::factory()->create();
        $from = Location::factory()->furniture()->inside($place)->create();
        $to = Location::factory()->furniture()->inside($place)->create();
        $box = Location::factory()->box()->inside($from)->create();
        $done = false;

        // Another tab's deletion finishes while the move waits for the user.
        DB::listen(function (QueryExecuted $query) use ($box, &$done): void {
            if (! $done && str_contains($query->sql, 'from [users]') && str_contains($query->sql, 'updlock')) {
                $done = true;
                DB::table('locations')->where('id', $box->id)->delete();
            }
        });

        $this->actingAs($place->user)
            ->patch(route('locations.parent.update', $box), ['parent_id' => $to->id])
            ->assertSessionHasErrors(['parent_id' => 'That location can\'t be found. It may have been deleted. Please choose another.']);

        $this->assertTrue($done);
    }
}
