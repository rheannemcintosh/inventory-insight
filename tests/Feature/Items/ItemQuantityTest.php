<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ItemQuantityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 09:59:59');
    }

    #[DataProvider('actions')]
    public function test_guests_cannot_change_or_confirm_a_quantity(string $route)
    {
        $item = $this->passata();
        $before = $item->getAttributes();

        $this->patch(route($route, $item), $this->input())->assertRedirect(route('login'));

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    #[DataProvider('actions')]
    public function test_nobody_can_tell_that_another_users_item_exists(string $route)
    {
        config(['app.debug' => false]);
        $item = $this->passata();
        $before = $item->getAttributes();
        $this->actingAs(User::factory()->create());

        // An invalid change gets the same answer too.
        foreach ([$this->input(), []] as $input) {
            $anothers = $this->patchJson(route($route, $item), $input)->assertNotFound();
            $unused = $this->patchJson(route($route, $item->id + 1), $input)->assertNotFound();

            $this->assertSame($anothers->getContent(), $unused->getContent());
        }

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    #[DataProvider('actions')]
    public function test_an_item_deleted_in_another_tab_cannot_be_found(string $route)
    {
        $item = $this->passata();
        $user = $item->location->user;
        $item->delete();

        $this->actingAs($user)->patch(route($route, $item), $this->input())->assertNotFound();

        $item = $this->passata();
        $user = $item->location->user;
        $item->location->delete();

        $this->actingAs($user)->patch(route($route, $item), $this->input())->assertNotFound();
        $this->actingAs($user)->patch('/items/'.str_repeat('9', 30).'/quantity', $this->input())->assertNotFound();
    }

    /**
     * @param  string  $after  Part of the query that the other tab gets in after.
     */
    #[DataProvider('momentsToDelete')]
    public function test_an_item_deleted_with_its_location_part_way_through_cannot_be_found(string $route, string $after)
    {
        $item = $this->passata();
        $user = $item->location->user;
        $entries = Activity::query()->count();
        $deleted = false;

        DB::listen(function (QueryExecuted $query) use ($item, $after, &$deleted): void {
            if (! $deleted && str_contains($query->sql, $after)) {
                $deleted = true;
                DB::table('items')->where('id', $item->id)->delete();
                DB::table('locations')->where('id', $item->location_id)->delete();
            }
        });

        $this->actingAs($user)->patch(route($route, $item), $this->input())->assertNotFound();

        $this->assertTrue($deleted);
        $this->assertSame($entries, Activity::query()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function momentsToDelete(): array
    {
        return [
            'before changing is allowed' => ['items.quantity.update', 'from [items]'],
            'before confirming is allowed' => ['items.confirmation.update', 'from [items]'],
            'before a change is saved' => ['items.quantity.update', 'from [locations]'],
            'before a confirmation is saved' => ['items.confirmation.update', 'from [locations]'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return [
            'change' => ['items.quantity.update'],
            'confirm' => ['items.confirmation.update'],
        ];
    }

    public function test_a_new_quantity_is_shown_and_accurate_as_of_today()
    {
        $item = $this->passata();

        $this->actingAs($item->location->user)
            ->followingRedirects()
            ->patch(route('items.quantity.update', $item), $this->input())
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $item->location_id)
                ->has('items', 1)
                ->where('items.0.quantity', 5)
                ->where('items.0.accurateOn', '2026-12-30')
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Passata updated.']));

        $this->assertSame(
            ['quantity' => 5, 'accurate_on' => '2026-12-30'],
            $this->latestEntry($item)->attribute_changes['attributes'],
        );
    }

    public function test_an_earlier_date_can_be_picked_even_one_before_the_saved_date()
    {
        $item = $this->passata();

        $this->change($item, ['accurate_on' => '2026-11-01'])->assertSessionHasNoErrors();

        $this->assertSame(5, $item->refresh()->quantity);
        $this->assertSame('2026-11-01', $item->accurate_on->toDateString());
    }

    public function test_an_item_stays_in_the_location_when_there_are_none_left()
    {
        $item = $this->passata();

        $this->actingAs($item->location->user)
            ->followingRedirects()
            ->patch(route('items.quantity.update', $item), $this->input(['quantity' => '0']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 1)
                ->where('items.0.id', $item->id)
                ->where('items.0.quantity', 0));
    }

    public function test_changing_a_quantity_leaves_the_name_type_of_use_and_location()
    {
        $item = $this->passata();
        $before = $item->only(['name', 'use', 'location_id']);

        $this->change($item, [
            'name' => 'Changed',
            'use' => 'use_up',
            'location_id' => Location::factory()->for($item->location->user)->create()->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(5, $item->refresh()->quantity);
        $this->assertSame($before, $item->only(['name', 'use', 'location_id']));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidQuantities')]
    public function test_an_invalid_quantity_or_date_is_explained_and_the_item_stays_as_it_was(array $input, string $message)
    {
        $item = $this->passata();
        $before = $item->getAttributes();

        $this->change($item, $input)
            ->assertRedirect(route('locations.show', $item->location_id))
            ->assertSessionHasErrors([array_key_first($input) => $message]);

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQuantities(): array
    {
        return [
            'no quantity' => [['quantity' => ''], 'Please enter a quantity.'],
            'a quantity below zero' => [['quantity' => '-1'], 'The quantity must be a whole number, 0 or more.'],
            'part of one' => [['quantity' => '1.5'], 'The quantity must be a whole number, 0 or more.'],
            'a quantity over the limit' => [['quantity' => '1000001'], 'The quantity cannot be more than 1,000,000.'],
            'no date' => [['accurate_on' => ''], 'Please enter a date.'],
            'a date that does not exist' => [['accurate_on' => '2026-02-30'], 'Please enter a valid date.'],
            'a date in the future' => [['accurate_on' => '2026-12-31'], 'The date cannot be in the future.'],
        ];
    }

    public function test_confirming_makes_it_accurate_as_of_today_and_leaves_the_quantity()
    {
        $item = $this->passata();

        $this->actingAs($item->location->user)
            ->followingRedirects()
            ->patch(route('items.confirmation.update', $item), ['accurate_on' => '2026-12-30'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $item->location_id)
                ->where('items.0.quantity', 3)
                ->where('items.0.accurateOn', '2026-12-30')
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Passata confirmed.']));

        $this->assertSame(
            ['accurate_on' => '2026-12-30'],
            $this->latestEntry($item)->attribute_changes['attributes'],
        );
    }

    public function test_a_quantity_sent_when_confirming_is_ignored()
    {
        $item = $this->passata();

        $this->confirm($item, ['quantity' => '99', 'name' => 'Changed'])->assertSessionHasNoErrors();

        $this->assertSame(3, $item->refresh()->quantity);
        $this->assertSame('Passata', $item->name);
        $this->assertSame('2026-12-30', $item->accurate_on->toDateString());
    }

    public function test_confirming_twice_on_the_same_day_changes_nothing_the_second_time()
    {
        $item = $this->passata();
        $this->confirm($item)->assertSessionHasNoErrors();
        $before = $item->refresh()->getAttributes();
        $entries = Activity::query()->count();

        $this->travel(5)->minutes();
        $this->confirm($item)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $item->location_id));

        $this->assertSame($before, $item->refresh()->getAttributes());
        $this->assertSame($entries, Activity::query()->count());
    }

    public function test_confirming_where_it_is_still_yesterday_leaves_the_later_date()
    {
        $item = $this->passata(['accurate_on' => '2026-12-30']);

        $this->confirm($item, ['accurate_on' => '2026-12-29'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-30', $item->refresh()->accurate_on->toDateString());
    }

    #[DataProvider('invalidConfirmations')]
    public function test_an_invalid_date_from_the_device_is_explained_and_the_item_stays_as_it_was(?string $date, string $message)
    {
        $item = $this->passata();
        $before = $item->getAttributes();

        $this->confirm($item, ['accurate_on' => $date])->assertSessionHasErrors(['accurate_on' => $message]);

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function invalidConfirmations(): array
    {
        return [
            'no date' => [null, 'Please enter a date.'],
            'not a date' => ['today', 'Please enter a valid date.'],
            'a date in the future' => ['2026-12-31', 'The date on your device is in the future. Please correct it and try again.'],
        ];
    }

    /**
     * Three jars, last counted a while ago.
     *
     * @param  array<string, mixed>  $details
     */
    private function passata(array $details = []): Item
    {
        return Item::factory()->create([
            'name' => 'Passata',
            'quantity' => 3,
            'accurate_on' => '2026-12-01',
            ...$details,
        ])->refresh();
    }

    /**
     * What the form sends for five of an item, counted today.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $changes = []): array
    {
        return ['quantity' => '5', 'accurate_on' => '2026-12-30', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function change(Item $item, array $input = []): TestResponse
    {
        return $this->actingAs($item->location->user)
            ->from(route('locations.show', $item->location_id))
            ->patch(route('items.quantity.update', $item), $this->input($input));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function confirm(Item $item, array $input = []): TestResponse
    {
        return $this->actingAs($item->location->user)
            ->patch(route('items.confirmation.update', $item), ['accurate_on' => '2026-12-30', ...$input]);
    }

    private function latestEntry(Item $item): Activity
    {
        return Activity::query()->forSubject($item)->latest('id')->firstOrFail();
    }
}
