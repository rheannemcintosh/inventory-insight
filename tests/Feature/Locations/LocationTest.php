<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Exceptions\InvalidLocationPlacement;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<array{LocationKind, string}>  $structure
     */
    #[DataProvider('exampleStructures')]
    public function test_the_example_structures_can_be_stored(array $structure)
    {
        $user = User::factory()->create();
        $parent = null;

        foreach ($structure as [$kind, $name]) {
            $location = new Location(['kind' => $kind, 'name' => $name]);
            $location->user()->associate($user);
            $location->parent()->associate($parent);
            $location->save();

            $parent = $location;
        }

        $location = $user->places()->sole();

        foreach ($structure as $depth => [$kind, $name]) {
            $this->assertSame($kind, $location->kind);
            $this->assertSame($name, $location->name);
            $this->assertTrue($location->user->is($user));

            if ($depth < count($structure) - 1) {
                $child = $location->children()->sole();
                $this->assertTrue($child->parent->is($location));
                $location = $child;
            }
        }

        $this->assertCount(0, $location->children);
    }

    /**
     * @return array<string, array{list<array{LocationKind, string}>}>
     */
    public static function exampleStructures(): array
    {
        return [
            'Kitchen down to Box 1' => [[
                [LocationKind::Place, 'Current Flat'],
                [LocationKind::Room, 'Kitchen'],
                [LocationKind::FurnitureGroup, 'Top Cupboards'],
                [LocationKind::Furniture, 'Top Cupboard 1'],
                [LocationKind::Shelf, 'Shelf 1'],
                [LocationKind::Box, 'Box 1'],
            ]],
            'Bedroom down to Box 1' => [[
                [LocationKind::Place, 'Current Flat'],
                [LocationKind::Room, 'Bedroom'],
                [LocationKind::FurnitureGroup, 'Bedside Tables'],
                [LocationKind::Furniture, 'Bedside Table 2'],
                [LocationKind::Drawer, 'Drawer 1'],
                [LocationKind::Box, 'Box 1'],
            ]],
        ];
    }

    public function test_a_description_can_be_255_characters_or_none()
    {
        $longest = Location::factory()->create(['description' => str_repeat('a', 255)]);
        $none = Location::factory()->create(['description' => null]);

        $this->assertSame(str_repeat('a', 255), $longest->refresh()->description);
        $this->assertNull($none->refresh()->description);
    }

    #[DataProvider('everyPairOfKinds')]
    public function test_a_location_can_only_be_inside_a_kind_from_a_higher_level(LocationKind $parentKind, LocationKind $childKind, bool $allowed)
    {
        $parent = $this->locationOfKind($parentKind);

        if (! $allowed) {
            $this->expectException(InvalidLocationPlacement::class);
            $this->expectExceptionMessage("A location of kind [{$childKind->value}] cannot be inside one of kind [{$parentKind->value}].");
        }

        $child = Location::factory()->kind($childKind)->inside($parent)->create();

        $this->assertTrue($child->refresh()->parent->is($parent));
    }

    /**
     * Every kind inside every other, apart from places, which are never inside
     * anything. The levels are written out here so that the test does not
     * repeat the code it is checking.
     *
     * @return array<string, array{LocationKind, LocationKind, bool}>
     */
    public static function everyPairOfKinds(): array
    {
        $allowed = [
            'place' => ['room', 'furniture_group', 'furniture', 'shelf', 'drawer', 'other', 'box'],
            'room' => ['furniture_group', 'furniture', 'shelf', 'drawer', 'other', 'box'],
            'furniture_group' => ['furniture', 'shelf', 'drawer', 'other', 'box'],
            'furniture' => ['shelf', 'drawer', 'other', 'box'],
            'shelf' => ['box'],
            'drawer' => ['box'],
            'other' => ['box'],
            'box' => [],
        ];

        $pairs = [];

        foreach ($allowed as $parent => $children) {
            foreach (array_diff(array_keys($allowed), ['place']) as $child) {
                $isAllowed = in_array($child, $children, true);
                $pairs["{$child} inside {$parent} is ".($isAllowed ? 'allowed' : 'rejected')] = [
                    LocationKind::from($parent),
                    LocationKind::from($child),
                    $isAllowed,
                ];
            }
        }

        return $pairs;
    }

    public function test_a_place_cannot_be_inside_another_location()
    {
        $place = Location::factory()->create();

        $this->expectException(InvalidLocationPlacement::class);
        $this->expectExceptionMessage('A place cannot be inside another location.');

        Location::factory()->place()->inside($place)->create();
    }

    #[DataProvider('kindsOtherThanPlace')]
    public function test_every_other_kind_must_be_inside_another_location(LocationKind $kind)
    {
        $this->expectException(InvalidLocationPlacement::class);
        $this->expectExceptionMessage("A location of kind [{$kind->value}] must be inside another location.");

        Location::factory()->kind($kind)->create();
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kindsOtherThanPlace(): array
    {
        return [
            'room' => [LocationKind::Room],
            'furniture group' => [LocationKind::FurnitureGroup],
            'furniture' => [LocationKind::Furniture],
            'shelf' => [LocationKind::Shelf],
            'drawer' => [LocationKind::Drawer],
            'other' => [LocationKind::Other],
            'box' => [LocationKind::Box],
        ];
    }

    public function test_a_location_cannot_be_inside_another_users_location()
    {
        $place = Location::factory()->create();

        $this->expectException(InvalidLocationPlacement::class);
        $this->expectExceptionMessage("A location cannot be inside another user's location.");

        Location::factory()->box()->inside($place)->create(['user_id' => User::factory()]);
    }

    public function test_a_location_cannot_be_inside_itself()
    {
        $box = Location::factory()->box()->inside(Location::factory()->create())->create();

        $this->expectException(InvalidLocationPlacement::class);
        $this->expectExceptionMessage('A location cannot be inside itself.');

        $box->parent()->associate($box)->save();
    }

    public function test_a_location_cannot_become_a_kind_that_cannot_hold_what_is_inside_it()
    {
        $furniture = Location::factory()->furniture()->inside(Location::factory()->create())->create();
        Location::factory()->shelf()->inside($furniture)->create();

        $this->expectException(InvalidLocationPlacement::class);
        $this->expectExceptionMessage('A location of kind [shelf] cannot be inside one of kind [box].');

        $furniture->update(['kind' => LocationKind::Box]);
    }

    public function test_a_rejected_placement_saves_nothing()
    {
        $place = Location::factory()->create();

        try {
            Location::factory()->place()->inside($place)->create();
            $this->fail('The placement was not rejected.');
        } catch (InvalidLocationPlacement) {
            $this->assertDatabaseCount('locations', 1);
        }
    }

    public function test_the_same_name_can_be_used_in_different_locations()
    {
        $place = Location::factory()->create();
        $shelfOne = Location::factory()->shelf()->inside($place)->create();
        $shelfTwo = Location::factory()->shelf()->inside($place)->create();

        Location::factory()->box()->inside($shelfOne)->create(['name' => 'Box 1']);
        Location::factory()->box()->inside($shelfTwo)->create(['name' => 'Box 1']);

        $this->assertSame(2, Location::query()->where('name', 'Box 1')->count());
    }

    public function test_the_database_rejects_two_places_with_the_same_name_in_any_case()
    {
        $place = Location::factory()->create(['name' => 'Kitchen']);

        $this->expectException(UniqueConstraintViolationException::class);

        Location::factory()->for($place->user)->create(['name' => 'kitchen']);
    }

    public function test_names_that_differ_only_by_an_emoji_are_different()
    {
        $place = Location::factory()->create(['name' => 'Box']);

        foreach (['Box 📦', 'Box 🎁', '📦', '🎁'] as $name) {
            Location::factory()->for($place->user)->create(['name' => $name]);
        }

        $this->assertDatabaseCount('locations', 5);
    }

    public function test_a_location_cannot_be_added_to_one_that_has_been_deleted()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->make();
        $place->delete();

        $this->expectException(ModelNotFoundException::class);

        $box->save();
    }

    public function test_deleting_a_location_deletes_everything_inside_it_and_leaves_the_rest()
    {
        $place = Location::factory()->create();
        $group = Location::factory()->furnitureGroup()->inside($place)->create();
        $furniture = Location::factory()->furniture()->inside($group)->create();
        $shelves = Location::factory()->count(2)->shelf()->inside($furniture)->create();
        $box = Location::factory()->box()->inside($shelves[0])->create();

        $sibling = Location::factory()->furnitureGroup()->inside($place)->create();
        $boxInSibling = Location::factory()->box()->inside($sibling)->create();
        $otherPlace = Location::factory()->for($place->user)->create();
        $otherUsersPlace = Location::factory()->create();

        $this->assertTrue($group->delete());

        foreach ([$group, $furniture, ...$shelves, $box] as $deleted) {
            $this->assertModelMissing($deleted);
        }

        foreach ([$place, $sibling, $boxInSibling, $otherPlace, $otherUsersPlace] as $kept) {
            $this->assertModelExists($kept);
        }
    }

    public function test_deleting_a_user_deletes_their_locations_and_nobody_elses()
    {
        $user = User::factory()->create();
        $place = Location::factory()->for($user)->create();
        $drawer = Location::factory()->drawer()->inside($place)->create();
        Location::factory()->box()->inside($drawer)->create();
        Location::factory()->for($user)->create();

        $othersPlace = Location::factory()->create();
        $othersBox = Location::factory()->box()->inside($othersPlace)->create();

        $this->assertTrue($user->delete());

        $this->assertModelMissing($user);
        $this->assertEqualsCanonicalizing(
            [$othersPlace->id, $othersBox->id],
            Location::query()->pluck('id')->all(),
        );
    }

    public function test_a_user_with_locations_can_delete_their_account()
    {
        $user = User::factory()->create();
        $place = Location::factory()->for($user)->create();
        Location::factory()->box()->inside($place)->create();

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertModelMissing($user);
        $this->assertDatabaseEmpty('locations');
    }

    /**
     * A location of the given kind, directly inside a place unless it is one.
     */
    private function locationOfKind(LocationKind $kind): Location
    {
        $place = Location::factory()->create();

        return $kind === LocationKind::Place
            ? $place
            : Location::factory()->kind($kind)->inside($place)->create();
    }
}
