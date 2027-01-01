<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
use App\Enums\LocationKind;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AddItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 09:59:59');
    }

    public function test_guests_cannot_add_an_item()
    {
        $this->post(route('locations.items.store', Location::factory()->create()), $this->input())
            ->assertRedirect(route('login'));

        $this->assertDatabaseEmpty('items');
    }

    #[DataProvider('kinds')]
    public function test_an_item_can_be_added_to_every_kind_of_location(LocationKind $kind)
    {
        $location = $kind === LocationKind::Place
            ? Location::factory()->create()
            : Location::factory()->kind($kind)->inside(Location::factory()->create())->create();

        $this->actingAs($location->user)
            ->followingRedirects()
            ->post(route('locations.items.store', $location), $this->input(['accurate_on' => '2026-12-23']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $location->id)
                ->where('items', [[
                    'id' => $location->items()->sole()->id,
                    'name' => 'Passata',
                    'quantity' => 3,
                    'use' => 'use_up',
                    'useLabel' => 'Use Up',
                    'accurateOn' => '2026-12-23',
                ]])
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Passata added.']));
    }

    /**
     * @return array<string, array{LocationKind}>
     */
    public static function kinds(): array
    {
        return array_column(array_map(fn (LocationKind $kind): array => [$kind->value, [$kind]], LocationKind::cases()), 1, 0);
    }

    #[DataProvider('uses')]
    public function test_an_item_can_have_every_type_of_use(ItemUse $use)
    {
        $location = $this->addSuccessfully(['use' => $use->value]);

        $this->assertSame($use, $location->items()->sole()->use);
    }

    /**
     * @return array<string, array{ItemUse}>
     */
    public static function uses(): array
    {
        return [
            'use up' => [ItemUse::UseUp],
            'use until empty' => [ItemUse::UseUntilEmpty],
            'keep' => [ItemUse::Keep],
        ];
    }

    #[DataProvider('validDetails')]
    public function test_the_furthest_allowed_details_are_saved(string $field, string $value, mixed $saved)
    {
        $location = $this->addSuccessfully([$field => $value]);

        $this->assertSame($saved, $location->items()->sole()->attributesToArray()[$field]);
    }

    /**
     * @return array<string, array{string, string, mixed}>
     */
    public static function validDetails(): array
    {
        return [
            'none of it' => ['quantity', '0', 0],
            'the largest quantity' => ['quantity', '1000000', 1000000],
            'a quantity with a zero in front' => ['quantity', '05', 5],
            'a name of 100 characters' => ['name', str_repeat('a', 100), str_repeat('a', 100)],
            'a name of 50 emoji' => ['name', str_repeat('🧦', 50), str_repeat('🧦', 50)],
            'spaces around the name' => ['name', '  Passata  ', 'Passata'],
            'the earliest date' => ['accurate_on', '1900-01-01', '1900-01-01'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidDetails')]
    public function test_an_invalid_item_is_explained_and_not_saved(array $input, string $message)
    {
        $location = Location::factory()->create();

        $this->actingAs($location->user)
            ->from(route('locations.show', $location))
            ->post(route('locations.items.store', $location), $this->input($input))
            ->assertRedirect(route('locations.show', $location))
            ->assertSessionHasErrors([array_key_first($input) => $message]);

        $this->assertCount(1, session('errors')->getBag('default')->all());
        $this->assertDatabaseEmpty('items');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidDetails(): array
    {
        $notWhole = 'The quantity must be a whole number, 0 or more.';
        $tooMany = 'The quantity cannot be more than 1,000,000.';
        $notADate = 'Please enter a valid date.';

        return [
            'no name' => [['name' => ''], 'Please enter a name.'],
            'a name of only spaces' => [['name' => '   '], 'Please enter a name.'],
            'a name of 101 characters' => [['name' => str_repeat('a', 101)], 'The name cannot be longer than 100 characters.'],
            'a name of 51 emoji' => [['name' => str_repeat('🧦', 51)], 'The name cannot be longer than 100 characters.'],
            'a name that is not valid text' => [['name' => "\xB1\x31"], 'That contains characters that cannot be saved.'],
            'no type of use' => [['use' => null], 'Please choose a type of use.'],
            'an unknown type of use' => [['use' => 'borrow'], 'Please choose a type of use again.'],
            'a list of types of use' => [['use' => ['keep']], 'Please choose a type of use again.'],
            'no quantity' => [['quantity' => ''], 'Please enter a quantity.'],
            'a quantity below zero' => [['quantity' => '-1'], $notWhole],
            'part of one' => [['quantity' => '1.5'], $notWhole],
            'a quantity in scientific notation' => [['quantity' => '1e3'], $notWhole],
            'a quantity in words' => [['quantity' => 'three'], $notWhole],
            'a list of quantities' => [['quantity' => ['1']], $notWhole],
            'a quantity over the limit' => [['quantity' => '1000001'], $tooMany],
            'a quantity too big for any number' => [['quantity' => str_repeat('9', 40)], $tooMany],
            'no date' => [['accurate_on' => ''], 'Please enter a date.'],
            'a date that does not exist' => [['accurate_on' => '2026-02-30'], $notADate],
            'a date written another way' => [['accurate_on' => '30/12/2026'], $notADate],
            'a date and time' => [['accurate_on' => '2026-12-30 09:00'], $notADate],
            'a list of dates' => [['accurate_on' => ['2026-12-30']], $notADate],
            'a date too early for the database' => [['accurate_on' => '0000-01-01'], $notADate],
            'a date in the future' => [['accurate_on' => '2026-12-31'], 'The date cannot be in the future.'],
        ];
    }

    public function test_every_mistake_is_explained_at_once()
    {
        $location = Location::factory()->create();

        $this->actingAs($location->user)
            ->post(route('locations.items.store', $location))
            ->assertSessionHasErrors(['name', 'use', 'quantity', 'accurate_on']);

        $this->assertDatabaseEmpty('items');
    }

    public function test_today_is_allowed_where_it_is_already_tomorrow_but_no_later()
    {
        $location = Location::factory()->create();
        $this->actingAs($location->user);

        // Midnight at UTC+14, the first place where it is the 31st.
        $this->travelTo('2026-12-30 10:00:00');

        $this->post(route('locations.items.store', $location), $this->input(['accurate_on' => '2027-01-01']))
            ->assertSessionHasErrors(['accurate_on' => 'The date cannot be in the future.']);
        $this->post(route('locations.items.store', $location), $this->input(['accurate_on' => '2026-12-31']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-31', $location->items()->sole()->accurate_on->toDateString());
    }

    public function test_a_name_already_used_in_the_location_is_rejected_in_any_case()
    {
        $item = Item::factory()->create(['name' => 'Scissors']);
        $location = $item->location;
        $this->actingAs($location->user);

        foreach (['Scissors', 'scissors', 'SCISSORS', 'Scissors  '] as $name) {
            $this->post(route('locations.items.store', $location), $this->input(['name' => $name]))
                ->assertSessionHasErrors(['name' => 'There is already an item with that name in this location.']);
        }

        $this->assertSame(1, $location->items()->count());
    }

    public function test_the_same_name_can_be_used_in_another_location_or_by_a_location_inside()
    {
        $item = Item::factory()->create(['name' => 'Scissors']);
        $box = Location::factory()->box()->inside($item->location)->create(['name' => 'Box 1']);
        $this->actingAs($box->user);

        $this->post(route('locations.items.store', $box), $this->input(['name' => 'Scissors']))
            ->assertSessionHasNoErrors();
        $this->post(route('locations.items.store', $item->location), $this->input(['name' => 'Box 1']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('items', 3);
    }

    public function test_a_name_taken_after_it_was_checked_is_explained_in_the_same_way()
    {
        $location = Location::factory()->create();

        // A double click adds the same item between the check and the save.
        Item::creating(function (Item $item) use ($location): void {
            Item::withoutEvents(fn () => Item::factory()->for($location)->create(['name' => $item->name]));
        });

        $this->actingAs($location->user)
            ->post(route('locations.items.store', $location), $this->input())
            ->assertSessionHasErrors(['name' => 'There is already an item with that name in this location.']);
    }

    public function test_a_location_deleted_while_adding_to_it_cannot_be_found()
    {
        $location = Location::factory()->create();

        // Another tab deletes it between the check and the save.
        DB::listen(function (QueryExecuted $query) use ($location): void {
            if (str_contains($query->sql, 'count(*)')) {
                DB::table('locations')->where('id', $location->id)->delete();
            }
        });

        $this->actingAs($location->user)
            ->post(route('locations.items.store', $location), $this->input())
            ->assertNotFound();

        $this->assertDatabaseEmpty('items');
    }

    public function test_nobody_can_tell_that_another_users_location_exists_by_adding_to_it()
    {
        config(['app.debug' => false]);
        $location = Location::factory()->create();
        $this->actingAs(User::factory()->create());

        $anothers = $this->postJson(route('locations.items.store', $location), $this->input())->assertNotFound();
        $unused = $this->postJson(route('locations.items.store', $location->id + 1), $this->input())->assertNotFound();

        $this->assertSame($anothers->getContent(), $unused->getContent());
        $this->assertDatabaseEmpty('items');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function addSuccessfully(array $input): Location
    {
        $location = Location::factory()->create();

        $this->actingAs($location->user)
            ->post(route('locations.items.store', $location), $this->input($input))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $location));

        return $location;
    }

    /**
     * What the form sends for three of an item, counted today.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $changes = []): array
    {
        return [
            'name' => 'Passata',
            'use' => 'use_up',
            'quantity' => '3',
            'accurate_on' => '2026-12-30',
            ...$changes,
        ];
    }
}
