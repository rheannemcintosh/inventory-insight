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
        $this->assertHistory($this->place, [self::CREATED]);
        $this->assertHistory($this->group, [self::CREATED]);
    }

    public function test_a_location_older_than_the_activity_log_still_shows_when_it_was_created()
    {
        Activity::query()->delete();

        $this->assertHistory($this->group, [self::CREATED]);
    }

    public function test_changes_to_what_is_inside_are_only_in_its_own_history()
    {
        $box = Location::factory()->box()->inside($this->group)->create(['name' => 'Box 1']);

        $box->update(['name' => 'Cables']);
        $box->parent()->associate($this->place)->save();
        Location::factory()->box()->inside($this->group)->create()->delete();

        $this->assertHistory($this->group, [self::CREATED]);
        $this->assertHistory($this->place, [self::CREATED]);
        $this->assertSame(2, Activity::query()->whereMorphedTo('subject', $box)->where('event', 'updated')->count());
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
     * @param  list<array{string, string, list<array<string, string|null>>}>  $expected
     */
    private function assertHistory(Location $location, array $expected): void
    {
        $this->get(route('locations.history', $location))
            ->assertInertia(function (AssertableInertia $page) use ($expected): void {
                $page->component('locations/History')->has('entries', count($expected));

                foreach ($expected as $i => [$event, $at, $changes]) {
                    $page->where("entries.$i.event", $event)
                        ->where("entries.$i.at", $at)
                        ->where("entries.$i.changes", $changes);
                }
            });
    }
}
