<?php

namespace Tests\Feature\Items;

use App\Enums\ItemUse;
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

class EditItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_edit_an_item()
    {
        $item = $this->serum();
        $before = $item->getAttributes();

        $this->patch(route('items.update', $item), $this->input())->assertRedirect(route('login'));

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    public function test_nobody_can_tell_that_another_users_item_exists_by_editing_it()
    {
        config(['app.debug' => false]);
        $item = $this->serum();
        $before = $item->getAttributes();
        $this->actingAs(User::factory()->create());

        // An invalid change gets the same answer too.
        foreach ([$this->input(), []] as $input) {
            $anothers = $this->patchJson(route('items.update', $item), $input)->assertNotFound();
            $unused = $this->patchJson(route('items.update', $item->id + 1), $input)->assertNotFound();

            $this->assertSame($anothers->getContent(), $unused->getContent());
        }

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    public function test_an_item_deleted_in_another_tab_cannot_be_found()
    {
        $item = $this->serum();
        $user = $item->location->user;
        $item->delete();

        $this->actingAs($user)->patch(route('items.update', $item), $this->input())->assertNotFound();

        $item = $this->serum();
        $user = $item->location->user;
        $item->location->delete();

        $this->actingAs($user)->patch(route('items.update', $item), $this->input())->assertNotFound();
    }

    /**
     * @param  string  $after  Part of the query that the other tab gets in after.
     */
    #[DataProvider('momentsToDelete')]
    public function test_an_item_deleted_with_its_location_part_way_through_cannot_be_found(string $after)
    {
        $item = $this->serum();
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

        $this->actingAs($user)->patch(route('items.update', $item), $this->input())->assertNotFound();

        $this->assertTrue($deleted);
        $this->assertSame($entries, Activity::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function momentsToDelete(): array
    {
        return [
            'before editing is allowed' => ['from [items]'],
            'before it is saved' => ['count(*)'],
        ];
    }

    public function test_the_page_has_the_current_details_ready_to_change()
    {
        $item = $this->serum();

        $this->actingAs($item->location->user)
            ->get(route('locations.show', $item->location))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.id', $item->id)
                ->where('items.0.name', 'Face serum')
                ->where('items.0.use', 'use_until_empty')
                ->has('itemUses', 3));
    }

    public function test_new_details_are_shown_and_the_quantity_and_date_stay_the_same()
    {
        $item = $this->serum();

        $this->actingAs($item->location->user)
            ->followingRedirects()
            ->patch(route('items.update', $item), $this->input())
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Show')
                ->where('location.id', $item->location_id)
                ->where('items', [[
                    'id' => $item->id,
                    'name' => 'Night serum',
                    'quantity' => 2,
                    'use' => 'keep',
                    'useLabel' => 'Keep',
                    'accurateOn' => '2026-01-05',
                ]])
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Night serum updated.']));

        $entry = Activity::query()->forSubject($item)->latest('id')->firstOrFail();
        $this->assertSame(['name' => 'Night serum', 'use' => 'keep'], $entry->attribute_changes['attributes']);
    }

    public function test_a_quantity_date_or_location_sent_as_well_is_ignored()
    {
        $item = $this->serum();
        $other = Location::factory()->for($item->location->user)->create();
        $before = $item->only(['quantity', 'location_id']);

        $this->edit($item, ['quantity' => '99', 'accurate_on' => '2026-06-01', 'location_id' => $other->id])
            ->assertSessionHasNoErrors();

        $this->assertSame('Night serum', $item->refresh()->name);
        $this->assertSame($before, $item->only(['quantity', 'location_id']));
        $this->assertSame('2026-01-05', $item->accurate_on->toDateString());
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidChanges')]
    public function test_an_invalid_change_is_explained_and_the_item_stays_as_it_was(array $input, string $message)
    {
        $item = $this->serum();
        Item::factory()->for($item->location)->create(['name' => 'Scissors']);
        $before = $item->getAttributes();

        $this->edit($item, $input)
            ->assertRedirect(route('locations.show', $item->location_id))
            ->assertSessionHasErrors([array_key_first($input) => $message]);

        $this->assertSame($before, $item->refresh()->getAttributes());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'no name' => [['name' => ''], 'Please enter a name.'],
            'a name of 101 characters' => [['name' => str_repeat('a', 101)], 'The name cannot be longer than 100 characters.'],
            'a name already used in the location' => [['name' => 'scissors'], 'There is already an item with that name in this location.'],
            'no type of use' => [['use' => ''], 'Please choose a type of use.'],
            'an unknown type of use' => [['use' => 'borrow'], 'Please choose a type of use again.'],
        ];
    }

    public function test_a_name_used_in_another_location_can_be_taken()
    {
        $item = $this->serum();
        $box = Location::factory()->box()->inside($item->location)->create();
        Item::factory()->for($box)->create(['name' => 'Night serum']);

        $this->edit($item)->assertSessionHasNoErrors();

        $this->assertSame('Night serum', $item->refresh()->name);
    }

    public function test_only_the_case_of_a_name_can_be_changed()
    {
        $item = $this->serum();

        $this->edit($item, ['name' => 'FACE Serum'])->assertSessionHasNoErrors();

        $this->assertSame('FACE Serum', $item->refresh()->name);
    }

    public function test_saving_with_nothing_changed_changes_nothing()
    {
        $item = $this->serum();
        $before = $item->getAttributes();
        $entries = Activity::query()->count();

        $this->travel(5)->minutes();
        $this->edit($item, ['name' => 'Face serum', 'use' => 'use_until_empty'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.show', $item->location_id));

        $this->assertSame($before, $item->refresh()->getAttributes());
        $this->assertSame($entries, Activity::query()->count());
    }

    public function test_a_name_taken_after_it_was_checked_is_explained_in_the_same_way()
    {
        $item = $this->serum();

        // Another tab adds an item with the name between the check and the save.
        Item::updating(function (Item $item): void {
            Item::withoutEvents(fn () => Item::factory()->for($item->location)->create(['name' => $item->name]));
        });

        $this->edit($item)
            ->assertSessionHasErrors(['name' => 'There is already an item with that name in this location.']);

        $this->assertSame('Face serum', $item->refresh()->name);
    }

    public function test_a_corrected_name_shows_in_the_tree()
    {
        $place = Location::factory()->create();
        $box = Location::factory()->box()->inside($place)->create();
        $item = Item::factory()->for($box)->create(['name' => 'Pasata']);

        $this->actingAs($place->user)
            ->patch(route('items.update', $item), ['name' => 'Passata', 'use' => 'use_up'])
            ->assertSessionHasNoErrors();

        $this->get(route('locations.show', $place))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tree.0.items.0.name', 'Passata'));
    }

    /**
     * Two bottles, last counted a while ago.
     */
    private function serum(): Item
    {
        return Item::factory()->create([
            'name' => 'Face serum',
            'quantity' => 2,
            'use' => ItemUse::UseUntilEmpty,
            'accurate_on' => '2026-01-05',
        ])->refresh();
    }

    /**
     * What the form sends for a new name and type of use.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $changes = []): array
    {
        return ['name' => 'Night serum', 'use' => 'keep', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function edit(Item $item, array $input = []): TestResponse
    {
        return $this->actingAs($item->location->user)
            ->from(route('locations.show', $item->location_id))
            ->patch(route('items.update', $item), $this->input($input));
    }
}
