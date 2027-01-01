<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
use App\Enums\LocationKind;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ItemTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('kinds')]
    public function test_an_item_can_be_in_any_kind_of_location(LocationKind $kind)
    {
        $location = $kind === LocationKind::Place
            ? Location::factory()->create()
            : Location::factory()->kind($kind)->inside(Location::factory()->create())->create();

        $item = new Item([
            'name' => 'Passata',
            'quantity' => 3,
            'use' => ItemUse::UseUp,
            'accurate_on' => '2026-12-30',
        ]);
        $item->location()->associate($location)->save();

        $item = $location->items()->sole();
        $this->assertTrue($item->location->is($location));
        $this->assertSame('Passata', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertSame(ItemUse::UseUp, $item->use);
        $this->assertEquals(CarbonImmutable::parse('2026-12-30'), $item->accurate_on);
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kinds(): array
    {
        return array_column(array_map(fn (LocationKind $kind): array => [$kind->value, [$kind]], LocationKind::cases()), 1, 0);
    }

    public function test_the_type_of_use_is_one_of_three()
    {
        $this->assertSame(
            ['use_up' => 'Use Up', 'use_until_empty' => 'Use Until Empty', 'keep' => 'Keep'],
            array_combine(
                array_column(ItemUse::cases(), 'value'),
                array_map(fn (ItemUse $use): string => $use->label(), ItemUse::cases()),
            ),
        );

        foreach (ItemUse::cases() as $use) {
            $this->assertSame($use, Item::factory()->create(['use' => $use])->refresh()->use);
        }
    }

    public function test_a_quantity_can_be_zero()
    {
        $this->assertSame(0, Item::factory()->create(['quantity' => 0])->refresh()->quantity);
    }

    public function test_a_quantity_can_only_be_stored_as_a_whole_number()
    {
        $this->assertSame('int', Schema::getColumnType('items', 'quantity'));
    }

    public function test_the_database_rejects_a_quantity_below_zero()
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('items_quantity_check');

        Item::factory()->create(['quantity' => -1]);
    }

    public function test_the_database_rejects_two_items_with_the_same_name_in_a_location_in_any_case()
    {
        $item = Item::factory()->create(['name' => 'Scissors']);

        $this->expectException(UniqueConstraintViolationException::class);

        Item::factory()->for($item->location)->create(['name' => 'scissors']);
    }

    public function test_the_same_name_can_be_used_in_different_locations()
    {
        $drawer = Location::factory()->drawer()->inside(Location::factory()->create())->create();

        Item::factory()->for($drawer)->create(['name' => 'Scissors']);
        Item::factory()->for($drawer->parent)->create(['name' => 'Scissors']);

        $this->assertDatabaseCount('items', 2);
    }

    public function test_names_that_differ_only_by_an_emoji_are_different()
    {
        $location = Location::factory()->create();

        foreach (['Cable', 'Cable 🔌', 'Cable 💻', '🔌', '💻'] as $name) {
            Item::factory()->for($location)->create(['name' => $name]);
        }

        $this->assertSame(5, $location->items()->count());
    }

    public function test_correcting_a_name_leaves_the_accurate_as_of_date()
    {
        $item = Item::factory()->create(['accurate_on' => '2026-01-05']);

        $item->update(['name' => 'New Name']);

        $this->assertSame('2026-01-05', $item->refresh()->accurate_on->toDateString());
    }

    public function test_an_item_cannot_be_added_to_a_location_that_has_been_deleted()
    {
        $location = Location::factory()->create();
        $item = Item::factory()->for($location)->make();
        $location->delete();

        $this->expectException(ModelNotFoundException::class);

        $item->save();
    }

    public function test_deleting_a_location_deletes_the_items_in_it_and_everything_inside_it_and_leaves_the_rest()
    {
        $place = Location::factory()->create();
        $shelf = Location::factory()->shelf()->inside($place)->create();
        $box = Location::factory()->box()->inside($shelf)->create();
        $deleted = [
            ...Item::factory()->count(2)->for($shelf)->create(),
            ...Item::factory()->count(2)->for($box)->create(),
        ];

        $otherShelf = Location::factory()->shelf()->inside($place)->create();
        $kept = [
            Item::factory()->for($place)->create(),
            Item::factory()->for($otherShelf)->create(),
            Item::factory()->create(),
        ];

        $this->assertTrue($shelf->delete());

        foreach ([$shelf, $box, ...$deleted] as $model) {
            $this->assertModelMissing($model);
        }

        foreach ([$place, $otherShelf, ...$kept] as $model) {
            $this->assertModelExists($model);
        }
    }

    public function test_an_item_is_only_locked_after_its_user_and_location_so_that_a_move_and_a_deletion_cannot_clash()
    {
        $drawer = Location::factory()->drawer()->inside(Location::factory()->create())->create();
        $item = Item::factory()->for($drawer->parent)->create();

        DB::enableQueryLog();
        $item->location()->associate($drawer)->save();

        $locks = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $query): bool => str_contains($query, 'updlock'),
        ));
        $this->assertCount(3, $locks);
        $this->assertStringContainsString('[users]', $locks[0]);
        $this->assertStringContainsString('[locations]', $locks[1]);
        $this->assertStringContainsString('[items]', $locks[2]);
        $this->assertTrue($item->refresh()->location->is($drawer));
    }

    public function test_a_change_to_an_item_that_changed_since_it_was_loaded_keeps_both_and_logs_the_real_old_value()
    {
        $item = Item::factory()->create(['name' => 'Passata', 'quantity' => 4]);
        $loadedEarlier = Item::query()->findOrFail($item->id);
        $item->update(['name' => 'Tomato passata', 'quantity' => 3]);

        $loadedEarlier->update(['quantity' => 2]);

        $this->assertSame(['Tomato passata', 2], [$item->refresh()->name, $item->quantity]);
        $changes = Activity::query()->whereMorphedTo('subject', $item)->latest('id')->firstOrFail()->attribute_changes;
        $this->assertSame(['quantity' => 3], $changes['old']);
        $this->assertSame(['quantity' => 2], $changes['attributes']);
    }

    public function test_an_item_moved_since_it_was_loaded_is_not_moved_or_deleted_from_where_it_was()
    {
        $item = Item::factory()->create();
        [$second, $third] = Location::factory()->count(2)->for($item->location->user)->create();
        $moving = Item::query()->findOrFail($item->id);
        $deleting = Item::query()->findOrFail($item->id);
        $item->location()->associate($second)->save();
        $entries = Activity::query()->count();

        foreach ([fn () => $moving->location()->associate($third)->save(), fn () => $deleting->delete()] as $change) {
            try {
                $change();
                $this->fail('The change was made.');
            } catch (ModelNotFoundException) {
                $this->assertSame($second->id, $item->refresh()->location_id);
            }
        }

        $this->assertSame($entries, Activity::query()->count());
    }

    public function test_deleting_a_user_deletes_all_of_their_items_and_nobody_elses()
    {
        $user = User::factory()->create();
        $place = Location::factory()->for($user)->create();
        $box = Location::factory()->box()->inside($place)->create();
        Item::factory()->for($place)->create();
        Item::factory()->for($box)->create();
        Item::factory()->for(Location::factory()->for($user))->create();
        $other = Item::factory()->create();

        $this->assertTrue($user->delete());

        $this->assertModelMissing($user);
        $this->assertSame([$other->id], Item::query()->pluck('id')->all());
    }

    public function test_only_the_user_whose_location_it_is_in_can_see_or_change_an_item()
    {
        $box = Location::factory()->box()->inside(Location::factory()->create())->create();
        $item = Item::factory()->for($box)->create();
        $other = User::factory()->create();

        foreach (['view', 'update'] as $ability) {
            $this->assertTrue($box->user->can($ability, $item));

            $response = Gate::forUser($other)->inspect($ability, $item);
            $this->assertTrue($response->denied());
            $this->assertSame(404, $response->status());
        }
    }
}
