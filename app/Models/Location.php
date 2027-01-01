<?php

namespace App\Models;

use App\Collections\LocationCollection;
use App\Enums\LocationKind;
use App\Exceptions\InvalidLocationPlacement;
use Carbon\CarbonImmutable;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A place, such as a home or an office, or somewhere inside one, such as a room,
 * a shelf or a box. Every location except a place is inside another one.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $parent_id
 * @property LocationKind $kind
 * @property string $name
 * @property string|null $description
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[CollectedBy(LocationCollection::class)]
#[Fillable(['kind', 'name', 'description'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    use LogsActivity;

    protected static function booted(): void
    {
        static::saving(function (Location $location): void {
            if ($location->isDirty()) {
                User::lockWhatTheyHave([$location->getOriginal('user_id'), $location->user_id]);
            }

            if ($location->isDirty(['user_id', 'parent_id', 'kind'])) {
                $location->ensurePlacementIsValid();
            } elseif ($location->isDirty()) {
                // Stops if it has been deleted in another tab, rather than
                // recording a change to something that is gone.
                self::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
            }
        });
    }

    /**
     * Log every change to the location's own details, leaving out the timestamps.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('location')
            ->logOnly(['kind', 'name', 'description', 'parent_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Save whose location it is with each entry, so that the entries can be
     * deleted with the user even when the location is already gone. A move also
     * has the names of where it went from and to, as either could be renamed or
     * deleted later.
     */
    public function beforeActivityLogged(Activity $activity, string $event): void
    {
        $activity->setAttribute('user_id', $this->user_id);
        $changes = $activity->attribute_changes;

        if ($event === 'updated' && isset($changes['attributes']['parent_id'], $changes['old']['parent_id'])) {
            $names = self::query()
                ->whereKey([$changes['old']['parent_id'], $changes['attributes']['parent_id']])
                ->pluck('name', 'id');

            $activity->properties = collect(['moved' => [
                'from' => $names[$changes['old']['parent_id']] ?? null,
                'to' => $names[$changes['attributes']['parent_id']] ?? null,
            ]]);
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The location this one is directly inside, or null for a place.
     *
     * @return BelongsTo<Location, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * The locations directly inside this one.
     *
     * @return HasMany<Location, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The items directly in this location, not those in the locations inside it.
     *
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * Load everything inside this location, at every level, with one query for
     * the locations and one for the items at each level, however many there are.
     * The last level loaded is always empty, so that reading what is inside a
     * box needs no more queries.
     */
    public function loadEverythingInside(): static
    {
        return $this->load(array_map(
            fn (int $level): string => str_repeat('children.', $level).'items',
            range(0, LocationKind::Box->level()),
        ));
    }

    /**
     * The way to this location, from its place down to the location itself.
     */
    public function path(): LocationCollection
    {
        $path = new LocationCollection([$this]);

        for ($location = $this->parent; $location !== null; $location = $location->parent) {
            $path->prepend($location);
        }

        return $path;
    }

    /**
     * Every kind this location could be, given where it is and what is inside
     * it, in order. A place or a room has none to choose from.
     *
     * @return list<LocationKind>
     */
    public function possibleKinds(): array
    {
        if ($this->hasFixedKind()) {
            return [];
        }

        $kindsInside = $this->children()->get()->pluck('kind');

        return array_values(array_filter(
            $this->kindsThatFitWhereItIs(),
            fn (LocationKind $kind): bool => $kindsInside->every($kind->canContain(...)),
        ));
    }

    /**
     * Whether this location can never become another kind. A place is always a
     * place, and a room is always a room.
     */
    public function hasFixedKind(): bool
    {
        return in_array($this->kind, [LocationKind::Place, LocationKind::Room], true);
    }

    /**
     * Every kind this location could be, going only by what it is inside. It
     * cannot become a room, since it could not be changed back.
     *
     * @return list<LocationKind>
     */
    public function kindsThatFitWhereItIs(): array
    {
        return array_values(array_filter(
            $this->parent?->kind->containableKinds() ?? [],
            fn (LocationKind $kind): bool => $kind !== LocationKind::Room,
        ));
    }

    /**
     * Every location this one could be moved into, in any of the user's places,
     * in the order of the tree. It is never offered the one it is already in,
     * and a place has none to choose from.
     */
    public function possibleParents(): LocationCollection
    {
        return $this->allOfTheUsersInTreeOrder()
            ->filter(fn (Location $location): bool => $location->id !== $this->parent_id
                && $location->kind->canContain($this->kind))
            ->values();
    }

    /**
     * Every location the items in this one could be moved to, which is all of
     * the user's others, in the order of the tree.
     */
    public function possibleItemDestinations(): LocationCollection
    {
        return $this->allOfTheUsersInTreeOrder()->except([$this->id])->values();
    }

    /**
     * All of the locations of the user this one belongs to, in the order of the
     * tree. The path to each one is loaded, so that reading it needs no more
     * queries.
     */
    private function allOfTheUsersInTreeOrder(): LocationCollection
    {
        $locations = self::query()->where('user_id', $this->user_id)->get();
        $byId = $locations->keyBy('id');

        return $locations
            ->each(fn (Location $location) => $location->setRelation(
                'parent',
                $location->parent_id === null ? null : $byId->get($location->parent_id),
            ))
            ->inTreeOrder();
    }

    /**
     * How many locations are inside this one, counting every level. Load
     * everything inside it first, so that this needs no queries of its own.
     */
    public function countInside(): int
    {
        return $this->children->reduce(
            fn (int $count, Location $child): int => $count + 1 + $child->countInside(),
            0,
        );
    }

    /**
     * How many items are in this location and in every location inside it. Each
     * one counts once, whatever its quantity. Load everything inside it first,
     * so that this needs no queries of its own.
     */
    public function countItemsInside(): int
    {
        return $this->children->reduce(
            fn (int $count, Location $child): int => $count + $child->countItemsInside(),
            $this->items->count(),
        );
    }

    /**
     * Save the location, holding on to the ones it depends on until it is done,
     * so that they cannot be changed or deleted in another tab meanwhile.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws InvalidLocationPlacement
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    /**
     * Delete everything inside this location, deepest first, then the items in
     * it, and then the location itself. SQL Server does not allow a cascading
     * foreign key from a table to itself, so the database cannot do it, and
     * deleting each item here saves an activity entry for it.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            // Nothing can be added inside it, or moved out of it, once this has
            // both locks.
            User::lockWhatTheyHave([$this->user_id]);
            self::query()->whereKey($this->id)->lockForUpdate()->first();

            $this->children()->get()->each(fn (Location $child): ?bool => $child->delete());
            $this->items()->get()->each(fn (Item $item): ?bool => $item->delete());

            return parent::delete();
        });
    }

    /**
     * Check that this location is somewhere it can go, and that everything
     * already inside it still can be.
     *
     * @throws InvalidLocationPlacement
     */
    private function ensurePlacementIsValid(): void
    {
        if ($this->kind === LocationKind::Place) {
            if ($this->parent_id !== null) {
                throw InvalidLocationPlacement::placeInsideLocation();
            }
        } elseif ($this->parent_id === null) {
            throw InvalidLocationPlacement::notInsideLocation($this->kind);
        } elseif ($this->parent_id === $this->id) {
            throw InvalidLocationPlacement::insideItself();
        } else {
            // Fetched again because a loaded parent can be out of date, and
            // locked so that it stays as it is until this one is saved.
            self::ensureCanContain($this->parent()->lockForUpdate()->firstOrFail(), $this);
        }

        if ($this->exists) {
            self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            $this->children()->get()->each(fn (Location $child) => self::ensureCanContain($this, $child));
        }
    }

    /**
     * @throws InvalidLocationPlacement
     */
    private static function ensureCanContain(Location $parent, Location $child): void
    {
        if ($parent->user_id !== $child->user_id) {
            throw InvalidLocationPlacement::insideAnotherUsersLocation();
        }

        if (! $parent->kind->canContain($child->kind)) {
            throw InvalidLocationPlacement::kindCannotContain($parent->kind, $child->kind);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'parent_id' => 'integer',
            'kind' => LocationKind::class,
        ];
    }
}
