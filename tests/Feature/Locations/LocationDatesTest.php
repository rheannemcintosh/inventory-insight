<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationDatesTest extends TestCase
{
    use RefreshDatabase;

    private const CREATED = '2026-12-28T09:00:00.000000Z';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 09:00:00');
    }

    #[DataProvider('kinds')]
    public function test_every_kind_shows_only_when_it_was_created_until_it_is_changed(LocationKind $kind)
    {
        $location = $kind === LocationKind::Place
            ? Location::factory()->create()
            : Location::factory()->kind($kind)->inside(Location::factory()->create())->create();

        $this->travelTo('2026-12-30 14:05:00');
        $this->assertDates($location, null);

        $location->update(['name' => 'New Name']);
        $this->assertDates($location, '2026-12-30T14:05:00.000000Z');
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kinds(): array
    {
        return array_column(array_map(fn (LocationKind $kind): array => [$kind->value, [$kind]], LocationKind::cases()), 1, 0);
    }

    public function test_the_updated_date_is_when_it_was_edited_or_moved()
    {
        $place = Location::factory()->create();
        $drawer = Location::factory()->drawer()->inside($place)->create();
        $box = Location::factory()->box()->inside($place)->create(['name' => 'Box 1']);
        $this->actingAs($box->user);

        $this->travelTo('2026-12-29 10:00:00');
        $this->patch(route('locations.update', $box), ['kind' => 'box', 'name' => 'Box 1', 'description' => 'Cables'])
            ->assertSessionHasNoErrors();
        $this->assertDates($box, '2026-12-29T10:00:00.000000Z');

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('locations.parent.update', $box), ['parent_id' => $drawer->id])
            ->assertSessionHasNoErrors();
        $this->assertDates($box, '2026-12-30T14:05:00.000000Z');
    }

    public function test_changes_to_what_is_inside_leave_the_outer_locations_dates_alone()
    {
        $place = Location::factory()->create();
        $drawer = Location::factory()->drawer()->inside($place)->create();
        $shelf = Location::factory()->shelf()->inside($place)->create();
        $box = Location::factory()->box()->inside($drawer)->create();
        $this->actingAs($place->user);

        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('locations.update', $box), ['kind' => 'box', 'name' => 'Cables'])->assertSessionHasNoErrors();
        $this->patch(route('locations.parent.update', $box), ['parent_id' => $shelf->id])->assertSessionHasNoErrors();
        $this->post(route('locations.children.store', $drawer), ['kind' => 'box', 'name' => 'New'])->assertSessionHasNoErrors();
        $this->delete(route('locations.destroy', $box));

        foreach ([$place, $drawer, $shelf] as $outer) {
            $this->assertDates($outer, null);
        }
    }

    private function assertDates(Location $location, ?string $updated): void
    {
        $this->actingAs($location->user)
            ->get(route('locations.show', $location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('timestamps', ['created' => self::CREATED, 'updated' => $updated]));
    }
}
