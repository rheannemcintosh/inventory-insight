<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property Carbon|null $password_changed_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Every location the user has, from places down to boxes.
     *
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /**
     * Save the user, only moving the updated date when their name or email
     * changes. Security settings have dates of their own, and signing in can
     * save the user too, such as by using up a recovery code.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return $this->exists && ! $this->isDirty(['name', 'email'])
            ? static::withoutTimestamps(fn (): bool => parent::save($options))
            : parent::save($options);
    }

    /**
     * The user's places, which everything else is inside.
     *
     * @return HasMany<Location, $this>
     */
    public function places(): HasMany
    {
        return $this->locations()->whereNull('parent_id');
    }

    /**
     * Give the user a new password, noting when. This is not done whenever the
     * stored password changes, because signing in can store the same password
     * again in a stronger form.
     */
    public function changePassword(string $password): void
    {
        $this->forceFill([
            'password' => $password,
            'password_changed_at' => now(),
        ])->save();
    }

    /**
     * Delete the user's places, and with them everything inside, before the
     * user, since the database cannot do it on delete.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            $this->places()->get()->each(fn (Location $place): ?bool => $place->delete());

            return parent::delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
