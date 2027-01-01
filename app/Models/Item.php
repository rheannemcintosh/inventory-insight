<?php

namespace App\Models;

use App\Collections\ItemCollection;
use App\Enums\ItemUse;
use App\Exceptions\InvalidLocationPlacement;
use Carbon\CarbonImmutable;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something kept in a location, with how many there are and the date that was
 * last known to be right. Whose item it is comes from its location.
 *
 * @property int $id
 * @property int $location_id
 * @property string $name
 * @property int $quantity
 * @property ItemUse $use
 * @property CarbonImmutable $accurate_on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[CollectedBy(ItemCollection::class)]
#[Fillable(['name', 'quantity', 'use', 'accurate_on'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    use LogsActivity;

    protected static function booted(): void
    {
        static::saving(function (Item $item): void {
            if ($item->isDirty()) {
                $item->lockWithLocation();
            }
        });
    }

    /**
     * Log every change to the item's own details, leaving out the timestamps.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('item')
            ->logOnly(['name', 'quantity', 'use', 'accurate_on', 'location_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Save whose item it is with each entry, and the names of where it went
     * from and to with a move, as Location does.
     */
    public function beforeActivityLogged(Activity $activity, string $event): void
    {
        $activity->setAttribute('user_id', $this->location->user_id);
        $changes = $activity->attribute_changes;

        if ($event === 'updated' && isset($changes['attributes']['location_id'], $changes['old']['location_id'])) {
            $names = Location::query()
                ->whereKey([$changes['old']['location_id'], $changes['attributes']['location_id']])
                ->pluck('name', 'id');

            $activity->properties = collect(['moved' => [
                'from' => $names[$changes['old']['location_id']] ?? null,
                'to' => $names[$changes['attributes']['location_id']] ?? null,
            ]]);
        }
    }

    /**
     * The location it is directly in.
     *
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Save the item and its activity entry together or not at all.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws ModelNotFoundException when it or its location has been deleted
     * @throws InvalidLocationPlacement when it is moving to another user
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    /**
     * Delete the item and save its activity entry together or not at all.
     *
     * @throws ModelNotFoundException when it has already been deleted
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            $this->lockWithLocation();

            return parent::delete();
        });
    }

    /**
     * Hold on to the item and the location it is in, and the one it is moving
     * from if it is moving, so that none of them can be changed or deleted in
     * another tab meanwhile. The user is always locked first, then locations,
     * then what is in them, as when a location is deleted. It stops if any of
     * it is already gone, the item is no longer where it was, or it is moving
     * to another user, rather than recording a change that did not happen.
     *
     * @throws ModelNotFoundException
     * @throws InvalidLocationPlacement
     */
    private function lockWithLocation(): void
    {
        $ids = array_unique(array_filter([$this->getOriginal('location_id'), $this->location_id]));

        User::lockWhatTheyHave(Location::query()->whereKey($ids)->pluck('user_id'));

        $locations = Location::query()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $this->setRelation('location', $locations->findOrFail($this->location_id));

        if ($this->exists) {
            $saved = self::query()
                ->whereKey($this->id)
                ->where('location_id', $this->getOriginal('location_id'))
                ->lockForUpdate()
                ->firstOrFail();

            // It could have been changed in another tab since it was loaded, so
            // this change is made to it as it is now. Otherwise its history
            // would have old values that it never had.
            $changes = $this->getDirty();
            $this->setRawAttributes($saved->getAttributes(), sync: true);
            $this->setRawAttributes([...$saved->getAttributes(), ...$changes]);
        }

        if ($locations->pluck('user_id')->unique()->count() > 1) {
            throw InvalidLocationPlacement::itemMovedToAnotherUser();
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'quantity' => 'integer',
            'use' => ItemUse::class,
            // The format keeps the time out of the activity log.
            'accurate_on' => 'immutable_date:Y-m-d',
        ];
    }
}
