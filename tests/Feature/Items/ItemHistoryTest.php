<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ItemHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const CREATED = ['created', '2026-12-28T09:00:00.000000Z', []];

    private Location $place;

    private Location $drawer;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 09:00:00');
        $this->place = Location::factory()->create(['name' => 'Current Flat']);
        $this->drawer = Location::factory()->drawer()->inside($this->place)->create(['name' => 'Drawer 1']);
        $this->item = Item::factory()->for($this->drawer)->create([
            'name' => 'Passata',
            'quantity' => 3,
            'use' => ItemUse::UseUp,
            'accurate_on' => '2026-12-28',
        ]);
        $this->actingAs($this->place->user);
    }

    public function test_each_change_is_listed_newest_first_with_its_old_and_new_values()
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->patch(route('items.update', $this->item), ['name' => 'Tomato Passata', 'use' => 'use_until_empty'])
            ->assertSessionHasNoErrors();
        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('items.quantity.update', $this->item), ['quantity' => 0, 'accurate_on' => '2026-12-30'])
            ->assertSessionHasNoErrors();

        $this->assertHistory([
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'quantity', 'label' => 'Quantity', 'old' => '3', 'new' => '0'],
                ['field' => 'accurate_on', 'label' => 'Accurate as of', 'old' => '2026-12-28', 'new' => '2026-12-30'],
            ]],
            ['updated', '2026-12-29T10:00:00.000000Z', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Passata', 'new' => 'Tomato Passata'],
                ['field' => 'use', 'label' => 'Type of use', 'old' => 'Use Up', 'new' => 'Use Until Empty'],
            ]],
            self::CREATED,
        ]);
    }

    public function test_confirming_a_quantity_shows_only_that_the_date_changed()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('items.confirmation.update', $this->item), ['accurate_on' => '2026-12-30'])
            ->assertSessionHasNoErrors();

        $this->assertHistory([
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'accurate_on', 'label' => 'Accurate as of', 'old' => '2026-12-28', 'new' => '2026-12-30'],
            ]],
            self::CREATED,
        ]);
    }

    public function test_a_move_shows_the_names_it_moved_from_and_to_even_once_they_are_gone()
    {
        $shelf = Location::factory()->shelf()->inside($this->place)->create(['name' => 'Shelf 1']);

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('items.location.update', $this->item), ['location_id' => $shelf->id])
            ->assertSessionHasNoErrors();
        $moved = [
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'location_id', 'label' => 'Location', 'old' => 'Drawer 1', 'new' => 'Shelf 1'],
            ]],
            self::CREATED,
        ];
        $this->assertHistory($moved);

        $this->delete(route('locations.destroy', $this->drawer));
        $shelf->update(['name' => 'Renamed']);

        $this->assertModelMissing($this->drawer);
        $this->assertHistory($moved);
    }

    public function test_an_item_that_has_not_been_changed_has_a_single_created_entry()
    {
        $this->assertHistory([self::CREATED]);
    }

    public function test_an_item_older_than_the_activity_log_still_shows_when_it_was_created()
    {
        Activity::query()->delete();

        $this->assertHistory([self::CREATED]);
    }

    public function test_changes_to_other_items_and_to_a_location_with_the_same_id_are_not_listed()
    {
        Item::factory()->for($this->drawer)->create()->update(['quantity' => 5]);
        // Ids can be the same in the two tables, so make sure that these are.
        $sameId = Activity::query()->whereMorphedTo('subject', $this->drawer)->sole()->replicate();
        $sameId->forceFill(['subject_id' => $this->item->id, 'event' => 'updated'])->save();

        $this->assertHistory([self::CREATED]);
    }

    public function test_the_page_has_when_it_was_created_and_last_updated()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $this->assertDates(null);

        $this->item->update(['quantity' => 2]);
        $this->assertDates('2026-12-30T14:05:00.000000Z');
    }

    public function test_the_page_has_the_path_to_the_location_it_is_in()
    {
        $this->get(route('items.history', $this->item))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('item', ['id' => $this->item->id, 'name' => 'Passata'])
                ->where('location', ['id' => $this->drawer->id, 'name' => 'Drawer 1'])
                ->where('path', [
                    ['id' => $this->place->id, 'name' => 'Current Flat'],
                    ['id' => $this->drawer->id, 'name' => 'Drawer 1'],
                ]));
    }

    public function test_another_users_history_gets_the_same_answer_as_one_that_does_not_exist()
    {
        config(['app.debug' => false]);
        $this->actingAs(User::factory()->create());

        $anothers = $this->getJson(route('items.history', $this->item))->assertNotFound();
        $missing = $this->getJson(route('items.history', 999999))->assertNotFound();

        $this->assertSame($missing->getContent(), $anothers->getContent());
    }

    public function test_the_history_of_a_deleted_item_cannot_be_found()
    {
        $this->item->delete();

        $this->get(route('items.history', $this->item))->assertNotFound();
    }

    public function test_guests_cannot_see_any_history()
    {
        auth()->logout();

        $this->get(route('items.history', $this->item))->assertRedirect(route('login'));
    }

    private function assertDates(?string $updated): void
    {
        $this->get(route('items.history', $this->item))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('timestamps', ['created' => self::CREATED[1], 'updated' => $updated]));
    }

    /**
     * @param  list<array{string, string, list<array<string, string|null>>}>  $expected
     */
    private function assertHistory(array $expected): void
    {
        $this->get(route('items.history', $this->item))
            ->assertInertia(function (AssertableInertia $page) use ($expected): void {
                $page->component('items/History')->has('entries', count($expected));

                foreach ($expected as $i => [$event, $at, $changes]) {
                    $page->where("entries.$i.event", $event)
                        ->where("entries.$i.at", $at)
                        ->where("entries.$i.changes", $changes);
                }
            });
    }
}
