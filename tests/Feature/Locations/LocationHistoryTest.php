<?php

namespace Tests\Feature\Locations;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LocationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const CREATED = ['created', '2026-12-28T09:00:00.000000Z', []];

    private Location $place;

    private Location $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 09:00:00');
        $this->place = Location::factory()->create(['name' => 'Current Flat']);
        $this->group = Location::factory()->furnitureGroup()->inside($this->place)->create(['name' => 'Cupboards']);
        $this->actingAs($this->place->user);
    }

    public function test_each_change_is_listed_newest_first_with_its_old_and_new_values()
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->patch(route('locations.update', $this->group), [
            'kind' => 'furniture_group', 'name' => 'Cupboards', 'description' => 'Plates',
        ])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('locations.update', $this->group), [
            'kind' => 'furniture', 'name' => 'Cupboard', 'description' => '',
        ])->assertSessionHasNoErrors();

        $this->assertHistory($this->group, [
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'kind', 'label' => 'Kind', 'old' => 'Furniture Group', 'new' => 'Furniture'],
                ['field' => 'name', 'label' => 'Name', 'old' => 'Cupboards', 'new' => 'Cupboard'],
                ['field' => 'description', 'label' => 'Description', 'old' => 'Plates', 'new' => null],
            ]],
            ['updated', '2026-12-29T10:00:00.000000Z', [
                ['field' => 'description', 'label' => 'Description', 'old' => null, 'new' => 'Plates'],
            ]],
            self::CREATED,
        ]);
    }

    public function test_a_move_shows_the_names_it_moved_from_and_to_even_once_they_are_gone()
    {
        $box = Location::factory()->box()->inside($this->group)->create();
        $drawer = Location::factory()->drawer()->inside($this->place)->create(['name' => 'Drawer 1']);

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('locations.parent.update', $box), ['parent_id' => $drawer->id])->assertSessionHasNoErrors();
        $moved = [
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'parent_id', 'label' => 'Inside', 'old' => 'Cupboards', 'new' => 'Drawer 1'],
            ]],
            self::CREATED,
        ];
        $this->assertHistory($box, $moved);

        $this->delete(route('locations.destroy', $this->group));
        $drawer->update(['name' => 'Renamed']);

        $this->assertModelMissing($this->group);
        $this->assertHistory($box, $moved);
    }

    public function test_a_location_that_has_not_been_changed_has_a_single_created_entry()
    {
        $this->assertHistory($this->group, [self::CREATED]);
    }

    public function test_a_location_older_than_the_activity_log_still_shows_when_it_was_created()
    {
        Activity::query()->delete();

        $this->assertHistory($this->group, [self::CREATED]);
    }

    public function test_something_added_inside_is_listed_with_its_name_and_kind()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $this->post(route('locations.children.store', $this->group), ['kind' => 'box', 'name' => 'Box 1'])
            ->assertSessionHasNoErrors();

        $this->assertHistory($this->group, [
            ['added', '2026-12-30T14:05:00.000000Z', $this->inside('Box 1', 'Box')],
            self::CREATED,
        ]);
    }

    public function test_a_move_is_listed_where_it_left_and_where_it_went()
    {
        $drawer = Location::factory()->drawer()->inside($this->place)->create(['name' => 'Drawer 1']);
        $box = Location::factory()->box()->inside($this->group)->create(['name' => 'Box 1']);

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('locations.parent.update', $box), ['parent_id' => $drawer->id])->assertSessionHasNoErrors();

        $this->assertHistory($this->group, [
            ['moved_out', '2026-12-30T14:05:00.000000Z', $this->inside('Box 1', 'Box', 'Drawer 1')],
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Box 1', 'Box')],
            self::CREATED,
        ]);
        $this->assertHistory($drawer, [
            ['moved_in', '2026-12-30T14:05:00.000000Z', $this->inside('Box 1', 'Box', 'Cupboards')],
            self::CREATED,
        ]);
    }

    public function test_something_deleted_from_inside_is_listed()
    {
        $box = Location::factory()->box()->inside($this->group)->create(['name' => 'Box 1']);

        $this->travelTo('2026-12-30 14:05:00');
        $this->delete(route('locations.destroy', $box));

        $this->assertHistory($this->group, [
            ['deleted', '2026-12-30T14:05:00.000000Z', $this->inside('Box 1', 'Box')],
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Box 1', 'Box')],
            self::CREATED,
        ]);
        $this->get(route('locations.history', $box))->assertNotFound();
    }

    public function test_its_own_changes_and_those_inside_it_are_in_one_list_newest_first()
    {
        $this->travelTo('2026-12-29 10:00:00');
        $box = Location::factory()->box()->inside($this->group)->create(['name' => 'Box 1']);
        $this->travelTo('2026-12-30 14:05:00');
        $this->group->update(['name' => 'Units']);
        $this->travelTo('2026-12-31 08:00:00');
        $box->delete();

        $this->assertHistory($this->group, [
            ['deleted', '2026-12-31T08:00:00.000000Z', $this->inside('Box 1', 'Box')],
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Cupboards', 'new' => 'Units'],
            ]],
            ['added', '2026-12-29T10:00:00.000000Z', $this->inside('Box 1', 'Box')],
            self::CREATED,
        ]);
    }

    public function test_only_what_is_directly_inside_is_listed()
    {
        $shelf = Location::factory()->shelf()->inside($this->group)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create();
        $box->parent()->associate($this->group)->save();
        $box->parent()->associate($shelf)->save();
        $box->delete();

        $this->assertHistory($this->place, [
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Cupboards', 'Furniture Group')],
            self::CREATED,
        ]);
    }

    public function test_moving_or_deleting_something_with_more_inside_it_is_a_single_entry()
    {
        $room = Location::factory()->room()->inside($this->place)->create(['name' => 'Kitchen']);
        $shelf = Location::factory()->shelf()->inside($this->group)->create(['name' => 'Shelf 1']);
        Location::factory()->box()->inside($shelf)->create();

        $shelf->parent()->associate($room)->save();
        $shelf->delete();

        $this->assertHistory($this->group, [
            ['moved_out', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf', 'Kitchen')],
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf')],
            self::CREATED,
        ]);
        $this->assertHistory($room, [
            ['deleted', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf')],
            ['moved_in', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf', 'Cupboards')],
            self::CREATED,
        ]);
    }

    public function test_changes_to_the_details_of_what_is_inside_are_only_in_its_own_history()
    {
        $shelf = Location::factory()->shelf()->inside($this->group)->create(['name' => 'Shelf 1']);

        $this->patch(route('locations.update', $shelf), ['kind' => 'drawer', 'name' => 'Drawer 1', 'description' => 'Cables'])
            ->assertSessionHasNoErrors();

        $this->assertHistory($this->group, [
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf')],
            self::CREATED,
        ]);
        $this->assertSame(1, Activity::query()->whereMorphedTo('subject', $shelf)->where('event', 'updated')->count());
    }

    public function test_each_entry_keeps_the_names_and_kind_from_the_time()
    {
        $room = Location::factory()->room()->inside($this->place)->create(['name' => 'Kitchen']);
        $shelf = Location::factory()->shelf()->inside($this->group)->create(['name' => 'Shelf 1']);

        $shelf->update(['name' => 'Drawer 1', 'kind' => 'drawer']);
        $shelf->parent()->associate($room)->save();
        $shelf->update(['name' => 'Drawer 2']);
        $room->update(['name' => 'Utility Room']);

        $expected = [
            ['moved_out', '2026-12-28T09:00:00.000000Z', $this->inside('Drawer 1', 'Drawer', 'Kitchen')],
            ['added', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf')],
            self::CREATED,
        ];
        $this->assertHistory($this->group, $expected);

        $room->delete();
        $this->assertModelMissing($shelf);
        $this->assertHistory($this->group, $expected);
    }

    public function test_a_move_of_something_older_than_the_activity_log_has_its_name_and_kind_from_the_time()
    {
        $room = Location::factory()->room()->inside($this->place)->create(['name' => 'Kitchen']);
        $renamed = Location::factory()->shelf()->inside($this->group)->create(['name' => 'Shelf 1']);
        $deleted = Location::factory()->box()->inside($this->group)->create(['name' => 'Box 1']);
        $unchanged = Location::factory()->drawer()->inside($this->group)->create(['name' => 'Drawer 1']);
        Activity::query()->delete();

        foreach ([$renamed, $deleted, $unchanged] as $location) {
            $location->parent()->associate($room)->save();
        }
        $renamed->update(['name' => 'Other 1', 'kind' => 'other']);
        $deleted->delete();

        $this->assertHistory($this->group, [
            ['moved_out', '2026-12-28T09:00:00.000000Z', $this->inside('Drawer 1', 'Drawer', 'Kitchen')],
            ['moved_out', '2026-12-28T09:00:00.000000Z', $this->inside('Box 1', 'Box', 'Kitchen')],
            ['moved_out', '2026-12-28T09:00:00.000000Z', $this->inside('Shelf 1', 'Shelf', 'Kitchen')],
            self::CREATED,
        ]);
    }

    public function test_the_page_has_the_path_to_the_location()
    {
        $this->get(route('locations.history', $this->group))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('location', ['id' => $this->group->id, 'name' => 'Cupboards'])
                ->where('path', [
                    ['id' => $this->place->id, 'name' => 'Current Flat'],
                    ['id' => $this->group->id, 'name' => 'Cupboards'],
                ]));
    }

    public function test_another_users_history_gets_the_same_answer_as_one_that_does_not_exist()
    {
        $this->actingAs(User::factory()->create());

        $anothers = $this->getJson(route('locations.history', $this->group))->assertNotFound();
        $missing = $this->getJson(route('locations.history', 999999))->assertNotFound();

        $this->assertSame($missing->json('message'), $anothers->json('message'));
    }

    public function test_guests_cannot_see_any_history()
    {
        auth()->logout();

        $this->get(route('locations.history', $this->group))->assertRedirect(route('login'));
    }

    /**
     * @return array{name: string, kindLabel: string, otherName: string|null}
     */
    private function inside(string $name, string $kindLabel, ?string $otherName = null): array
    {
        return ['name' => $name, 'kindLabel' => $kindLabel, 'otherName' => $otherName];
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
