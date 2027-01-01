<?php

namespace Tests\Feature\Locations;

use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LocationItemHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const SETUP = '2026-12-28T09:00:00.000000Z';

    private const LATER = '2026-12-30T14:05:00.000000Z';

    private const CREATED = ['created', self::SETUP, []];

    private Location $place;

    private Location $drawer;

    private Location $shelf;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 09:00:00');
        $this->place = Location::factory()->create(['name' => 'Current Flat']);
        $this->drawer = Location::factory()->drawer()->inside($this->place)->create(['name' => 'Drawer 1']);
        $this->shelf = Location::factory()->shelf()->inside($this->place)->create(['name' => 'Shelf 1']);
        $this->actingAs($this->place->user);
    }

    public function test_an_item_added_is_listed_with_its_name()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $this->post(route('locations.items.store', $this->drawer), [
            'name' => 'Passata', 'quantity' => 3, 'use' => 'use_up', 'accurate_on' => '2026-12-30',
        ])->assertSessionHasNoErrors();

        $this->assertHistory($this->drawer, [
            ['added', self::LATER, $this->item('Passata')],
            self::CREATED,
        ]);
    }

    public function test_a_move_is_listed_where_the_item_left_and_where_it_went()
    {
        $scissors = $this->scissors();

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('items.location.update', $scissors), ['location_id' => $this->shelf->id])
            ->assertSessionHasNoErrors();

        $this->assertHistory($this->drawer, [
            ['moved_out', self::LATER, $this->item('Scissors', 'Shelf 1')],
            ['added', self::SETUP, $this->item('Scissors')],
            self::CREATED,
        ]);
        $this->assertHistory($this->shelf, [
            ['moved_in', self::LATER, $this->item('Scissors', 'Drawer 1')],
            self::CREATED,
        ]);
    }

    public function test_a_deleted_item_is_listed_and_its_own_history_cannot_be_opened()
    {
        $scissors = $this->scissors();

        $this->travelTo('2026-12-30 14:05:00');
        $this->delete(route('locations.items.destroy', [$this->drawer, $scissors]));

        $this->assertHistory($this->drawer, [
            ['deleted', self::LATER, $this->item('Scissors')],
            ['added', self::SETUP, $this->item('Scissors')],
            self::CREATED,
        ]);
        $this->get(route('items.history', $scissors))->assertNotFound();
    }

    public function test_items_locations_and_its_own_changes_are_in_one_list_newest_first()
    {
        $box = Location::factory()->box()->inside($this->drawer)->create(['name' => 'Box 1']);
        $scissors = $this->scissors();
        $this->drawer->update(['name' => 'Top Drawer']);
        $box->parent()->associate($this->shelf)->save();
        $scissors->delete();

        $this->assertHistory($this->drawer, [
            ['deleted', self::SETUP, $this->item('Scissors')],
            ['moved_out', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => 'Shelf 1']],
            ['updated', self::SETUP, [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Drawer 1', 'new' => 'Top Drawer'],
            ]],
            ['added', self::SETUP, $this->item('Scissors')],
            ['added', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => null]],
            self::CREATED,
        ]);
    }

    public function test_changes_to_an_items_quantity_are_not_loaded()
    {
        $scissors = $this->scissors();
        foreach (range(10, 14) as $quantity) {
            $scissors->update(['quantity' => $quantity]);
        }

        $loaded = [];
        Activity::retrieved(function (Activity $activity) use (&$loaded) {
            $loaded[] = $activity->attribute_changes['attributes']['quantity'] ?? null;
        });

        $this->assertHistory($this->drawer, [
            ['added', self::SETUP, $this->item('Scissors')],
            self::CREATED,
        ]);
        $this->assertNotEmpty($loaded);
        $this->assertSame([], array_intersect(range(10, 14), $loaded));
    }

    public function test_an_item_with_the_same_id_as_a_location_is_not_mixed_up_with_it()
    {
        // One with the id of the location itself, and one with the id of a
        // location that is also inside it.
        $box = Location::factory()->box()->inside($this->drawer)->create(['name' => 'Box 1']);
        $sameAsDrawer = $this->itemWithId($this->drawer->id, 'Scissors');
        $sameAsBox = $this->itemWithId($box->id, 'Passata');

        $sameAsDrawer->update(['name' => 'Kitchen Scissors']);
        $this->drawer->update(['name' => 'Top Drawer']);
        foreach ([$sameAsDrawer, $sameAsBox] as $item) {
            $item->location()->associate($this->shelf)->save();
        }
        $box->parent()->associate($this->shelf)->save();

        $this->assertHistory($this->drawer, [
            ['moved_out', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => 'Shelf 1']],
            ['moved_out', self::SETUP, $this->item('Passata', 'Shelf 1')],
            ['moved_out', self::SETUP, $this->item('Kitchen Scissors', 'Shelf 1')],
            ['updated', self::SETUP, [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Drawer 1', 'new' => 'Top Drawer'],
            ]],
            ['added', self::SETUP, $this->item('Passata')],
            ['added', self::SETUP, $this->item('Scissors')],
            ['added', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => null]],
            self::CREATED,
        ]);
    }

    public function test_only_items_directly_in_a_location_are_listed()
    {
        $box = Location::factory()->box()->inside($this->shelf)->create(['name' => 'Box 1']);
        $scissors = $this->scissors($box);
        $scissors->location()->associate($this->drawer)->save();
        $scissors->location()->associate($box)->save();
        $scissors->delete();

        $this->assertHistory($this->shelf, [
            ['added', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => null]],
            self::CREATED,
        ]);
    }

    public function test_deleting_a_location_with_items_in_it_is_a_single_entry()
    {
        $box = Location::factory()->box()->inside($this->shelf)->create(['name' => 'Box 1']);
        $this->scissors($box);

        $this->travelTo('2026-12-30 14:05:00');
        $this->delete(route('locations.destroy', $box));

        $this->assertHistory($this->shelf, [
            ['deleted', self::LATER, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => null]],
            ['added', self::SETUP, ['name' => 'Box 1', 'kindLabel' => 'Box', 'otherName' => null]],
            self::CREATED,
        ]);
    }

    public function test_changes_to_an_items_details_are_only_in_its_own_history()
    {
        $scissors = $this->scissors();

        $this->patch(route('items.quantity.update', $scissors), ['quantity' => 2, 'accurate_on' => '2026-12-27'])
            ->assertSessionHasNoErrors();
        $this->patch(route('items.confirmation.update', $scissors), ['accurate_on' => '2026-12-28'])
            ->assertSessionHasNoErrors();
        $this->patch(route('items.update', $scissors), ['name' => 'Kitchen Scissors', 'use' => 'use_up'])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, Activity::query()->whereMorphedTo('subject', $scissors)->where('event', 'updated')->count());
        $this->assertHistory($this->drawer, [
            ['added', self::SETUP, $this->item('Scissors')],
            self::CREATED,
        ]);
    }

    public function test_each_entry_keeps_the_names_from_the_time()
    {
        $scissors = $this->scissors();
        $scissors->update(['name' => 'Kitchen Scissors']);
        $scissors->location()->associate($this->shelf)->save();
        $scissors->update(['name' => 'Old Scissors']);
        $this->shelf->update(['name' => 'Shelf 2']);

        $expected = [
            ['moved_out', self::SETUP, $this->item('Kitchen Scissors', 'Shelf 1')],
            ['added', self::SETUP, $this->item('Scissors')],
            self::CREATED,
        ];
        $this->assertHistory($this->drawer, $expected);

        $this->shelf->delete();
        $this->assertModelMissing($scissors);
        $this->assertHistory($this->drawer, $expected);
    }

    public function test_a_move_of_an_item_older_than_the_activity_log_has_its_name_from_the_time()
    {
        $renamed = $this->scissors();
        $unchanged = Item::factory()->for($this->drawer)->create(['name' => 'Passata']);
        Activity::query()->delete();

        foreach ([$renamed, $unchanged] as $item) {
            $item->location()->associate($this->shelf)->save();
        }
        $renamed->update(['name' => 'Old Scissors']);

        $this->assertHistory($this->drawer, [
            ['moved_out', self::SETUP, $this->item('Passata', 'Shelf 1')],
            ['moved_out', self::SETUP, $this->item('Scissors', 'Shelf 1')],
            self::CREATED,
        ]);
    }

    public function test_items_that_come_and_go_leave_the_date_a_location_was_last_updated()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $scissors = $this->scissors();
        $scissors->location()->associate($this->shelf)->save();
        $scissors->delete();

        foreach ([$this->drawer, $this->shelf] as $location) {
            $this->get(route('locations.show', $location))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('timestamps', ['created' => self::SETUP, 'updated' => null]));
        }
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_entries()
    {
        $comeAndGo = function (): void {
            $item = Item::factory()->for($this->drawer)->create();
            $item->location()->associate($this->shelf)->save();
            $box = Location::factory()->box()->inside($this->drawer)->create();
            $box->parent()->associate($this->shelf)->save();
        };
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('locations.history', $this->drawer))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $comeAndGo();
        $before = $countQueries();
        $comeAndGo();
        $comeAndGo();

        $this->assertSame($before, $countQueries());
    }

    public function test_another_user_cannot_see_the_items_in_a_locations_history()
    {
        $this->scissors();
        $this->actingAs(User::factory()->create());

        $anothers = $this->getJson(route('locations.history', $this->drawer))->assertNotFound();
        $missing = $this->getJson(route('locations.history', 999999))->assertNotFound();

        $this->assertSame($missing->json('message'), $anothers->json('message'));
    }

    private function scissors(?Location $location = null): Item
    {
        return Item::factory()->for($location ?? $this->drawer)->create(['name' => 'Scissors', 'accurate_on' => '2026-12-26']);
    }

    /**
     * An item in the drawer with a chosen id, which SQL Server only allows when
     * it is told to.
     */
    private function itemWithId(int $id, string $name): Item
    {
        $attributes = Item::factory()->for($this->drawer)->make(['name' => $name])->getAttributes();

        DB::unprepared('SET IDENTITY_INSERT items ON');

        try {
            return Item::query()->forceCreate(['id' => $id, ...$attributes]);
        } finally {
            DB::unprepared('SET IDENTITY_INSERT items OFF');
        }
    }

    /**
     * @return array{name: string, kindLabel: string, otherName: string|null}
     */
    private function item(string $name, ?string $otherName = null): array
    {
        return ['name' => $name, 'kindLabel' => 'Item', 'otherName' => $otherName];
    }

    /**
     * The last of each is the changes for something that happened to the
     * location itself, or what it was about for something inside it.
     *
     * @param  list<array{string, string, array<mixed>}>  $expected
     */
    private function assertHistory(Location $location, array $expected): void
    {
        $this->get(route('locations.history', $location))
            ->assertInertia(function (AssertableInertia $page) use ($expected): void {
                $page->component('locations/History')->has('entries', count($expected));

                foreach ($expected as $i => [$event, $at, $details]) {
                    $page->where("entries.$i.event", $event)
                        ->where("entries.$i.at", $at)
                        ->where("entries.$i.".(in_array($event, ['created', 'updated'], true) ? 'changes' : 'inside'), $details);
                }
            });
    }
}
