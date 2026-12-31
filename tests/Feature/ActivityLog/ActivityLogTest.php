<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_location_saves_an_entry_linked_to_it_and_the_user()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('locations.store'), ['name' => 'Current Flat', 'description' => 'Home']);

        $location = $user->places()->sole();
        $activity = $this->latestFor($location);
        $this->assertSame(['location', 'created'], [$activity->log_name, $activity->event]);
        $this->assertTrue($activity->causer->is($user));
        $this->assertSame([
            'attributes' => ['kind' => 'place', 'name' => 'Current Flat', 'description' => 'Home', 'parent_id' => null],
        ], $activity->attribute_changes->all());
    }

    public function test_updating_a_location_saves_only_what_changed()
    {
        $box = $this->boxInDrawer();

        $this->actingAs($box->user)->patch(route('locations.update', $box), [
            'kind' => 'box', 'name' => 'Cables', 'description' => $box->description,
        ])->assertSessionHasNoErrors();

        $activity = $this->latestFor($box);
        $this->assertSame(['location', 'updated'], [$activity->log_name, $activity->event]);
        $this->assertTrue($activity->causer->is($box->user));
        $this->assertSame(['attributes' => ['name' => 'Cables'], 'old' => ['name' => 'Box 1']], $activity->attribute_changes->all());
        $this->assertNull($activity->properties['moved'] ?? null);
    }

    public function test_a_kind_is_saved_as_its_stored_value()
    {
        $box = $this->boxInDrawer();
        $drawer = $box->parent;

        $drawer->update(['kind' => LocationKind::Shelf]);

        $this->assertSame(
            ['attributes' => ['kind' => 'shelf'], 'old' => ['kind' => 'drawer']],
            $this->latestFor($drawer)->attribute_changes->all(),
        );
    }

    public function test_an_update_that_changes_nothing_saves_no_entry()
    {
        $box = $this->boxInDrawer();

        $box->update(['name' => $box->name]);
        $box->touch();
        $box->user->update(['name' => $box->user->name]);
        $box->user->touch();

        $this->assertSame(['created'], $this->eventsFor($box));
        $this->assertSame(['created'], $this->eventsFor($box->user));
    }

    public function test_moving_a_location_saves_where_it_moved_from_and_to()
    {
        $box = $this->boxInDrawer();
        $from = $box->parent;
        $to = Location::factory()->shelf()->inside($from->parent)->create(['name' => 'Shelf 1']);

        $this->actingAs($box->user)
            ->patch(route('locations.parent.update', $box), ['parent_id' => $to->id])
            ->assertSessionHasNoErrors();

        $activity = $this->latestFor($box);
        $this->assertSame(
            ['attributes' => ['parent_id' => $to->id], 'old' => ['parent_id' => $from->id]],
            $activity->attribute_changes->all(),
        );
        $this->assertSame(['from' => 'Drawer 1', 'to' => 'Shelf 1'], $activity->properties['moved']);
    }

    public function test_deleting_a_location_saves_an_entry_for_it_and_everything_inside_it()
    {
        $box = $this->boxInDrawer();
        $drawer = $box->parent;
        $place = $drawer->parent;

        $this->actingAs($box->user)->delete(route('locations.destroy', $place));

        foreach ([$place, $drawer, $box] as $location) {
            $activity = $this->latestFor($location);
            $this->assertSame('deleted', $activity->event);
            $this->assertSame($location->name, $activity->attribute_changes['old']['name']);
            $this->assertTrue($activity->causer->is($box->user));
        }
    }

    public function test_registering_and_changing_a_name_or_email_saves_entries_for_the_user()
    {
        $this->post(route('register.store'), [
            'name' => 'Before',
            'email' => 'before@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $user = User::query()->sole();

        $activity = $this->latestFor($user);
        $this->assertSame(['user', 'created'], [$activity->log_name, $activity->event]);
        $this->assertSame(
            ['attributes' => ['name' => 'Before', 'email' => 'before@example.com']],
            $activity->attribute_changes->all(),
        );

        $this->patch(route('profile.update'), ['name' => 'Before', 'email' => 'after@example.com']);

        $activity = $this->latestFor($user);
        $this->assertSame(['user', 'updated'], [$activity->log_name, $activity->event]);
        $this->assertTrue($activity->causer->is($user));
        $this->assertSame(
            ['attributes' => ['email' => 'after@example.com'], 'old' => ['email' => 'before@example.com']],
            $activity->attribute_changes->all(),
        );
    }

    public function test_no_entry_ever_holds_a_secret()
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        $user->changePassword('new-password');
        app(EnableTwoFactorAuthentication::class)($user, true);
        $user->replaceRecoveryCode($user->recoveryCodes()[0]);
        $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'secret-credential', 'credential' => []]);
        // Changed together with something that is logged.
        $user->forceFill(['name' => 'New Name', 'password' => 'another-password', 'remember_token' => 'token'])->save();

        $entries = Activity::query()->get();
        $this->assertSame(['created', 'updated'], $entries->pluck('event')->all());

        foreach ($entries as $entry) {
            foreach ($entry->attribute_changes as $values) {
                $this->assertEmpty(array_diff(array_keys($values), ['name', 'email']));
            }
        }
    }

    public function test_deleting_a_user_deletes_every_entry_about_them_and_their_locations()
    {
        $box = $this->boxInDrawer();
        $user = $box->user;
        $this->actingAs($user);
        $box->update(['name' => 'Cables']);
        // Already gone by the time the account is deleted.
        $box->delete();

        $other = $this->boxInDrawer();
        $kept = Activity::query()->where('user_id', $other->user_id)->count();

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh());
        $this->assertSame(4, $kept);
        $this->assertSame($kept, Activity::query()->count());
        $this->assertSame(['created'], $this->eventsFor($other));
        $this->assertSame(['created'], $this->eventsFor($other->user));
    }

    public function test_a_save_after_a_deletion_in_another_tab_leaves_no_entry_behind()
    {
        $box = $this->boxInDrawer();
        $sameBox = Location::query()->findOrFail($box->id);
        $user = $box->user;
        $sameUser = User::query()->findOrFail($user->id);

        $user->delete();

        foreach ([$sameBox, $sameUser] as $model) {
            try {
                $model->update(['name' => 'Too Late']);
                $this->fail('It should not have been saved.');
            } catch (ModelNotFoundException) {
                $this->assertSame(0, Activity::query()->count());
            }
        }
    }

    public function test_a_change_is_not_saved_without_its_entry()
    {
        $user = User::factory()->create(['name' => 'Before']);
        Activity::creating(fn () => throw new RuntimeException('The entry could not be saved.'));

        try {
            $user->update(['name' => 'After']);
            $this->fail('It should not have been saved.');
        } catch (RuntimeException) {
            $this->assertSame('Before', $user->fresh()->name);
        } finally {
            Activity::flushEventListeners();
        }
    }

    /**
     * Box 1 in Drawer 1, in a place.
     */
    private function boxInDrawer(): Location
    {
        $drawer = Location::factory()->drawer()->inside(Location::factory()->create())->create(['name' => 'Drawer 1']);

        return Location::factory()->box()->inside($drawer)->create(['name' => 'Box 1']);
    }

    private function latestFor(Model $model): Activity
    {
        return Activity::query()->whereMorphedTo('subject', $model)->latest('id')->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function eventsFor(Model $model): array
    {
        return Activity::query()->whereMorphedTo('subject', $model)->orderBy('id')->pluck('event')->all();
    }
}
