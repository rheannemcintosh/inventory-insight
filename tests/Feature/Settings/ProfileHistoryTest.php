<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ProfileHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_change_is_listed_newest_first_with_its_old_and_new_values()
    {
        $user = $this->userCreatedAt('2026-12-28 09:00:00');

        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Middle', 'email' => 'first@example.com']);
        $this->travelTo('2026-12-30 14:05:00');
        $this->patch(route('profile.update'), ['name' => 'Last', 'email' => 'last@example.com']);

        $this->assertHistory($user, [
            ['updated', '2026-12-30T14:05:00.000000Z', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Middle', 'new' => 'Last'],
                ['field' => 'email', 'label' => 'Email address', 'old' => 'first@example.com', 'new' => 'last@example.com'],
            ]],
            ['updated', '2026-12-29T10:00:00.000000Z', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'First', 'new' => 'Middle'],
            ]],
            ['created', '2026-12-28T09:00:00.000000Z', []],
        ]);
    }

    public function test_an_account_that_has_not_been_changed_has_a_single_created_entry()
    {
        $user = $this->userCreatedAt('2026-12-28 09:00:00');

        $this->assertHistory($user, [['created', '2026-12-28T09:00:00.000000Z', []]]);
    }

    public function test_an_account_older_than_the_activity_log_still_shows_when_it_was_created()
    {
        $user = $this->userCreatedAt('2026-12-28 09:00:00');
        Activity::query()->delete();

        $this->assertHistory($user, [['created', '2026-12-28T09:00:00.000000Z', []]]);
    }

    public function test_changes_to_security_settings_are_not_listed()
    {
        $user = $this->userCreatedAt('2026-12-28 09:00:00');

        $user->changePassword('new-password');
        $user->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();
        $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'laptop', 'credential' => []]);

        $this->assertHistory($user, [['created', '2026-12-28T09:00:00.000000Z', []]]);
    }

    public function test_another_users_changes_are_not_listed()
    {
        $user = $this->userCreatedAt('2026-12-28 09:00:00');
        User::factory()->create()->update(['name' => 'Someone Else']);

        $this->assertHistory($user, [['created', '2026-12-28T09:00:00.000000Z', []]]);
    }

    public function test_guests_cannot_see_any_history()
    {
        $this->get(route('profile.history'))->assertRedirect(route('login'));
    }

    private function userCreatedAt(string $time): User
    {
        $this->travelTo($time);

        return User::factory()->create(['name' => 'First', 'email' => 'first@example.com']);
    }

    /**
     * @param  list<array{string, string, list<array<string, string|null>>}>  $expected
     */
    private function assertHistory(User $user, array $expected): void
    {
        $this->actingAs($user)
            ->get(route('profile.history'))
            ->assertInertia(function (Assert $page) use ($expected): void {
                $page->component('settings/ProfileHistory')->has('entries', count($expected));

                foreach ($expected as $i => [$event, $at, $changes]) {
                    $page->where("entries.$i.event", $event)
                        ->where("entries.$i.at", $at)
                        ->where("entries.$i.changes", $changes);
                }
            });
    }
}
