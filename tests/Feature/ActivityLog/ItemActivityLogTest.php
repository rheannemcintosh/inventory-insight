<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\ItemUse;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ItemActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_item_saves_an_entry_linked_to_it_and_the_user()
    {
        $item = $this->passata();

        $activity = $this->latestFor($item);
        $this->assertSame(['item', 'created'], [$activity->log_name, $activity->event]);
        $this->assertSame($item->location->user_id, (int) $activity->user_id);
        $this->assertSame(['attributes' => [
            'name' => 'Passata',
            'quantity' => 3,
            'use' => 'use_up',
            'accurate_on' => '2026-12-30',
            'location_id' => $item->location_id,
        ]], $activity->attribute_changes->all());
    }

    public function test_updating_an_item_saves_only_what_changed()
    {
        $item = $this->passata();

        $item->update(['name' => 'Passata', 'quantity' => 2, 'accurate_on' => '2026-12-31']);

        $activity = $this->latestFor($item);
        $this->assertSame(['item', 'updated'], [$activity->log_name, $activity->event]);
        $this->assertSame([
            'attributes' => ['quantity' => 2, 'accurate_on' => '2026-12-31'],
            'old' => ['quantity' => 3, 'accurate_on' => '2026-12-30'],
        ], $activity->attribute_changes->all());
        $this->assertNull($activity->properties['moved'] ?? null);
    }

    public function test_an_update_that_changes_nothing_saves_no_entry()
    {
        $item = $this->passata()->refresh();

        $item->update(['quantity' => '3', 'use' => 'use_up', 'accurate_on' => '2026-12-30']);
        $item->touch();

        $this->assertSame(['created'], $this->eventsFor($item));
    }

    public function test_moving_an_item_saves_where_it_moved_from_and_to()
    {
        $item = $this->passata();
        $from = $item->location;
        $to = Location::factory()->shelf()->inside($from)->create(['name' => 'Shelf 1']);

        $item->location()->associate($to)->save();

        $activity = $this->latestFor($item);
        $this->assertSame(
            ['attributes' => ['location_id' => $to->id], 'old' => ['location_id' => $from->id]],
            $activity->attribute_changes->all(),
        );
        $this->assertSame(['from' => 'Kitchen', 'to' => 'Shelf 1'], $activity->properties['moved']);
    }

    public function test_deleting_a_location_saves_an_entry_for_each_item_in_it_and_inside_it()
    {
        $item = $this->passata();
        $kitchen = $item->location;
        $box = Location::factory()->box()->inside($kitchen)->create();
        $inBox = Item::factory()->for($box)->create(['name' => 'Scissors']);

        $kitchen->delete();

        foreach ([$item, $inBox] as $deleted) {
            $activity = $this->latestFor($deleted);
            $this->assertSame('deleted', $activity->event);
            $this->assertSame($deleted->name, $activity->attribute_changes['old']['name']);
            $this->assertSame($deleted->location_id, $activity->attribute_changes['old']['location_id']);
            $this->assertSame($kitchen->user_id, (int) $activity->user_id);
        }
    }

    public function test_deleting_a_user_deletes_every_entry_about_their_items()
    {
        $item = $this->passata();
        $user = $item->location->user;
        // Already gone by the time the account is deleted.
        $item->delete();
        Item::factory()->for($user->places()->sole())->create();
        $other = $this->passata();

        $user->delete();

        $this->assertSame(
            [$other->id],
            Activity::query()->where('log_name', 'item')->pluck('subject_id')->map(intval(...))->all(),
        );
    }

    public function test_a_change_after_a_deletion_in_another_tab_leaves_no_entry_behind()
    {
        $item = $this->passata();
        $sameItem = Item::query()->findOrFail($item->id);
        $item->delete();

        foreach ([fn () => $sameItem->update(['quantity' => 1]), fn () => $sameItem->delete()] as $change) {
            try {
                $change();
                $this->fail('It should not have been saved.');
            } catch (ModelNotFoundException) {
                $this->assertSame(['created', 'deleted'], $this->eventsFor($item));
            }
        }
    }

    public function test_an_item_is_not_changed_or_deleted_without_its_entry()
    {
        $item = $this->passata();
        Activity::creating(fn () => throw new RuntimeException('The entry could not be saved.'));

        try {
            foreach ([fn () => $item->update(['quantity' => 1]), fn () => $item->delete()] as $change) {
                try {
                    $change();
                    $this->fail('It should not have been saved.');
                } catch (RuntimeException) {
                    $this->assertSame(3, Item::query()->findOrFail($item->id)->quantity);
                }
            }
        } finally {
            Activity::flushEventListeners();
        }
    }

    /**
     * Three of an item in a place called Kitchen.
     */
    private function passata(): Item
    {
        return Item::factory()->for(Location::factory()->state(['name' => 'Kitchen']))->create([
            'name' => 'Passata',
            'quantity' => 3,
            'use' => ItemUse::UseUp,
            'accurate_on' => '2026-12-30',
        ]);
    }

    private function latestFor(Item $item): Activity
    {
        return Activity::query()->whereMorphedTo('subject', $item)->latest('id')->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function eventsFor(Item $item): array
    {
        return Activity::query()->whereMorphedTo('subject', $item)->orderBy('id')->pluck('event')->all();
    }
}
