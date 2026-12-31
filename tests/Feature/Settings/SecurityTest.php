<?php

namespace Tests\Feature\Settings;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;
use Mockery\MockInterface;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);
        Features::passkeys([
            'confirmPassword' => true,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                ->where('canManagePasskeys', true)
                ->where('passkeys', [])
                ->where('canManageTwoFactor', true)
                ->where('twoFactorEnabled', false),
            );
    }

    public function test_security_page_requires_password_confirmation_when_enabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create();

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $response = $this->actingAs($user)
            ->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_security_page_renders_without_two_factor_when_feature_is_disabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                ->where('canManagePasskeys', false)
                ->where('passkeys', [])
                ->where('canManageTwoFactor', false)
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_password_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect(route('security.edit'));
    }

    public function test_the_date_two_factor_authentication_was_turned_on_is_shown()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->withTwoFactor()->create(['two_factor_confirmed_at' => '2026-12-27 08:15:00']);

        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page
            ->where('twoFactorEnabled', true)
            ->where('twoFactorEnabledAt', '2026-12-27T08:15:00.000000Z'));
    }

    public function test_no_two_factor_date_is_shown_when_it_is_off()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $this->securityPageFor(User::factory()->create())->assertInertia(fn (Assert $page) => $page
            ->where('twoFactorEnabled', false)
            ->where('twoFactorEnabledAt', null));
    }

    public function test_turning_two_factor_authentication_off_and_on_again_shows_the_latest_date()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $this->partialMock(TwoFactorAuthenticationProvider::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('generateSecretKey')->andReturn('SECRET')
            ->shouldReceive('verify')->andReturn(true));
        $user = User::factory()->withTwoFactor()->create(['two_factor_confirmed_at' => '2026-12-27 08:15:00']);

        app(DisableTwoFactorAuthentication::class)($user);
        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page->where('twoFactorEnabledAt', null));

        $this->travelTo('2026-12-30 14:05:00');
        app(EnableTwoFactorAuthentication::class)($user);
        app(ConfirmTwoFactorAuthentication::class)($user, '123456');

        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page
            ->where('twoFactorEnabledAt', '2026-12-30T14:05:00.000000Z'));
    }

    public function test_passkeys_show_when_they_were_added_and_last_used()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $user = User::factory()->create();

        foreach (['Laptop' => null, 'Phone' => '2026-12-30 14:05:00'] as $name => $lastUsedAt) {
            $user->passkeys()->make(['name' => $name, 'credential_id' => $name, 'credential' => []])
                ->forceFill([
                    'last_used_at' => $lastUsedAt,
                    'created_at' => $name === 'Laptop' ? '2026-12-29 10:00:00' : '2026-12-28 09:00:00',
                ])
                ->save();
        }

        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page
            ->has('passkeys', 2)
            ->where('passkeys.0.name', 'Laptop')
            ->where('passkeys.0.created_at', '2026-12-29T10:00:00.000000Z')
            ->where('passkeys.0.last_used_at', null)
            ->where('passkeys.1.name', 'Phone')
            ->where('passkeys.1.created_at', '2026-12-28T09:00:00.000000Z')
            ->where('passkeys.1.last_used_at', '2026-12-30T14:05:00.000000Z'));
    }

    public function test_a_user_can_remove_their_own_passkey()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $user = User::factory()->create();
        $passkey = $this->passkeyFor($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('security.edit'))
            ->delete(route('passkey.destroy', $passkey))
            ->assertRedirect(route('security.edit'));

        $this->assertModelMissing($passkey);
    }

    public function test_a_user_cannot_remove_another_users_passkey()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $passkey = $this->passkeyFor(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $passkey))
            ->assertForbidden();

        $this->assertModelExists($passkey);
    }

    public function test_changing_the_password_shows_when_it_was_changed()
    {
        $user = User::factory()->create();

        $this->travelTo('2026-12-30 14:05:00');
        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors();

        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page
            ->where('passwordChangedAt', '2026-12-30T14:05:00.000000Z'));
    }

    public function test_resetting_the_password_shows_when_it_was_changed()
    {
        $user = User::factory()->create();

        $this->travelTo('2026-12-30 14:05:00');
        $this->post(route('password.update'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page
            ->where('passwordChangedAt', '2026-12-30T14:05:00.000000Z'));
    }

    public function test_no_password_date_is_shown_until_it_is_changed()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'New Name', 'email' => $user->email]);

        $this->securityPageFor($user)->assertInertia(fn (Assert $page) => $page->where('passwordChangedAt', null));
    }

    /**
     * Signing in stores the same password again when the way passwords are
     * protected gets stronger, which is not the user changing it.
     */
    public function test_a_password_stored_again_at_sign_in_does_not_count_as_changed()
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['password' => $old = Hash::make('password', ['rounds' => 5])]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
        $this->assertNotSame($old, $user->refresh()->password);
        $this->assertNull($user->password_changed_at);
    }

    private function passkeyFor(User $user): Passkey
    {
        return $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'laptop', 'credential' => []]);
    }

    private function securityPageFor(User $user): TestResponse
    {
        return $this->actingAs($user->refresh())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();
    }
}
