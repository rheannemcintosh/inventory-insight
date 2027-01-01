<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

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
    use HasFactory, LogsActivity, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Log changes to only the name and email, so that a password or any other
     * secret can never be saved in an entry.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logOnly(['name', 'email'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Save whose account it is with each entry, as Location does.
     */
    public function beforeActivityLogged(Activity $activity, string $event): void
    {
        $activity->setAttribute('user_id', $this->id);
    }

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
     * The change and its activity entry are saved together or not at all. It
     * stops if the account has been deleted in another tab, so that no entry
     * is left behind with the user's details.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws ModelNotFoundException
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            if ($this->exists && $this->isDirty()) {
                self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            }

            return $this->exists && ! $this->isDirty(['name', 'email'])
                ? static::withoutTimestamps(fn (): bool => parent::save($options))
                : parent::save($options);
        });
    }

    /**
     * Wait for anything else that is changing these users' locations or items,
     * and make it wait for this until the transaction is done. Everything that
     * changes, moves or deletes one does this before it locks any of them or
     * reads what is inside them. Two changes can then never wait for each
     * other, and nothing can be moved out of a location while it is deleted.
     *
     * @param  iterable<int, int|null>  $ids
     */
    public static function lockWhatTheyHave(iterable $ids): void
    {
        self::query()
            ->whereKey(collect($ids)->filter()->unique()->values()->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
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
     * Delete the user's places, and with them every location and item inside,
     * before the user, since the database cannot do it on delete. Every
     * activity entry about any of them goes last, because deleting them saves
     * more.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            self::lockWhatTheyHave([$this->id]);

            $this->places()->get()->each(fn (Location $place): ?bool => $place->delete());

            $deleted = parent::delete();

            Activity::query()->where('user_id', $this->id)->delete();

            return $deleted;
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
