<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_only_the_created_date_shows_for_an_account_that_has_not_been_changed()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $user = User::factory()->create();
        $this->travelTo('2026-12-31 09:30:00');

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Profile')
                ->where('timestamps.created', '2026-12-30T14:05:00.000000Z')
                ->where('timestamps.updated', null));
    }

    #[DataProvider('profileChanges')]
    public function test_the_updated_date_is_when_the_name_or_email_was_changed(array $change)
    {
        $this->travelTo('2026-12-30 14:05:00');
        $user = User::factory()->create(['name' => 'Before', 'email' => 'before@example.com']);

        $this->travelTo('2026-12-31 09:30:00');
        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Before', 'email' => 'before@example.com', ...$change])
            ->assertSessionHasNoErrors();

        $this->travelTo('2027-01-01 10:00:00');
        $this->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('timestamps.created', '2026-12-30T14:05:00.000000Z')
                ->where('timestamps.updated', '2026-12-31T09:30:00.000000Z'));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function profileChanges(): array
    {
        return [
            'name' => [['name' => 'After']],
            'email' => [['email' => 'after@example.com']],
        ];
    }

    public function test_saving_the_same_details_leaves_the_account_not_updated()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $user = User::factory()->create();

        $this->travelTo('2026-12-31 09:30:00');
        $this->actingAs($user)->patch(route('profile.update'), $user->only(['name', 'email']));

        $this->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('timestamps.updated', null));
    }

    public function test_signing_in_and_security_changes_leave_the_account_not_updated()
    {
        $this->travelTo('2026-12-30 14:05:00');
        $user = User::factory()->withTwoFactor()->create();
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('password', ['rounds' => 5])]);

        // Stores the password again in the way the app now protects them.
        $this->travelTo('2026-12-31 09:30:00');
        $this->assertTrue(Auth::attempt(['email' => $user->email, 'password' => 'password']));
        $user->refresh()->replaceRecoveryCode('recovery-code-1');
        $user->update(['password' => 'new-password']);

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('timestamps.updated', null));
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
