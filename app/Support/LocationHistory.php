<?php

namespace App\Support;

use App\Enums\LocationKind;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * The changes made to a location itself, including moves, and the locations and
 * items that were added to, moved in or out of, or deleted from directly inside
 * it. Other changes to what is inside it are only in the history of the location
 * or item that changed.
 *
 * @extends History<Location>
 *
 * @phpstan-import-type HistoryInsideEntry from History
 */
final class LocationHistory extends History
{
    protected function labels(): array
    {
        return [
            'kind' => __('Kind'),
            'name' => __('Name'),
            'description' => __('Description'),
            'parent_id' => __('Inside'),
        ];
    }

    protected function entries(Model $model): array
    {
        $activities = Activity::query()
            ->where('user_id', $model->user_id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $own) => $own
                    ->whereMorphedTo('subject', $model)
                    ->where('event', 'updated'))
                ->orWhere(fn (Builder $locations) => $this->whereCameOrWent($locations, new Location, $model))
                ->orWhere(fn (Builder $items) => $this->whereCameOrWent($items, new Item, $model)))
            ->orderByDesc('id')
            ->get();

        // An item can have the same id as the location.
        $isInside = fn (Activity $activity): bool => $this->isAboutItem($activity)
            || (int) $activity->subject_id !== $model->id;
        [$ofItems, $ofLocations] = $activities->filter($isInside)->partition($this->isAboutItem(...));
        $details = $this->detailsAtTheTime($model, $ofLocations, Location::query())
            + $this->detailsAtTheTime($model, $ofItems, Item::query());

        $entries = [];

        foreach ($activities as $activity) {
            $entries[] = $isInside($activity)
                ? $this->inside($activity, $model, $details[$activity->id])
                : $this->updated($activity);
        }

        return $entries;
    }

    /**
     * A kind shows as its name in the app. A move, of a location or an item,
     * shows the names the two locations had at the time, which were saved with it.
     */
    protected function value(Activity $activity, string $field, string $side): ?string
    {
        $value = parent::value($activity, $field, $side);

        return match ($field) {
            'kind' => LocationKind::tryFrom((string) $value)?->label() ?? $value,
            'parent_id', 'location_id' => $activity->properties['moved'][$side === 'old' ? 'from' : 'to'] ?? null,
            default => $value,
        };
    }

    /**
     * Only activities where something of the given type arrived directly inside
     * the location or left it.
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function whereCameOrWent(Builder $query, Location|Item $type, Location $location): Builder
    {
        $field = $this->containerField($type->getMorphClass());

        return $query
            ->where('subject_type', $type->getMorphClass())
            ->where(fn (Builder $either) => $either
                ->where(fn (Builder $arrived) => $arrived
                    ->whereIn('event', ['created', 'updated'])
                    ->where("attribute_changes->attributes->{$field}", $location->id))
                ->orWhere(fn (Builder $left) => $left
                    ->whereIn('event', ['updated', 'deleted'])
                    ->where("attribute_changes->old->{$field}", $location->id)));
    }

    private function isAboutItem(Activity $activity): bool
    {
        return $activity->subject_type === (new Item)->getMorphClass();
    }

    /**
     * The field that says which location something of this type is directly in.
     *
     * @return 'location_id'|'parent_id'
     */
    private function containerField(?string $subjectType): string
    {
        return $subjectType === (new Item)->getMorphClass() ? 'location_id' : 'parent_id';
    }

    /**
     * The entry for something that arrived directly inside the location or left
     * it. A move also has the name of the location at the other end of it.
     *
     * @param  array{name: string|null, kind: string|null}  $details
     * @return HistoryInsideEntry
     */
    private function inside(Activity $activity, Location $location, array $details): array
    {
        $field = $this->containerField($activity->subject_type);

        $event = match (true) {
            $activity->event === 'created' => 'added',
            $activity->event === 'deleted' => 'deleted',
            (int) parent::value($activity, $field, 'old') === $location->id => 'moved_out',
            default => 'moved_in',
        };

        return [
            'key' => 'activity-'.$activity->id,
            'event' => $event,
            'at' => (string) $activity->created_at?->toJSON(),
            'inside' => [
                'name' => $details['name'],
                'kindLabel' => $details['kind'],
                'otherName' => match ($event) {
                    'moved_in' => $this->value($activity, $field, 'old'),
                    'moved_out' => $this->value($activity, $field, 'attributes'),
                    default => null,
                },
            ],
        ];
    }

    /**
     * The name and kind each location or item had when each activity happened. A
     * move is saved with only what changed, so they come from the last activity
     * up to then that has them. One older than the activity log might not have
     * one, so then they come from what the next change replaced, or from the
     * location or item itself if they have never changed. An item has no kind, so
     * it says that it is an item.
     *
     * @template TInside of Location|Item
     *
     * @param  Collection<int, Activity>  $activities  All about the same type.
     * @param  Builder<TInside>  $query  For that type.
     * @return array<int, array{name: string|null, kind: string|null}>
     */
    private function detailsAtTheTime(Location $location, Collection $activities, Builder $query): array
    {
        if ($activities->isEmpty()) {
            return [];
        }

        $ids = $activities->pluck('subject_id')->unique()->all();
        // Put in the query itself, as SQL Server limits how many bindings it can have.
        $current = $query->whereIntegerInRaw('id', $ids)->get()->keyBy('id');
        // Only those that can have a name or kind, as an item can have many more
        // changes to its quantity.
        $all = Activity::query()
            ->where('user_id', $location->user_id)
            ->where('subject_type', $query->getModel()->getMorphClass())
            ->whereIntegerInRaw('subject_id', $ids)
            ->where(fn (Builder $either) => $either
                ->whereNotNull('attribute_changes->attributes->name')
                ->orWhereNotNull('attribute_changes->old->name')
                ->orWhereNotNull('attribute_changes->attributes->kind')
                ->orWhereNotNull('attribute_changes->old->kind'))
            ->orderBy('id')
            ->get()
            ->groupBy('subject_id');

        $details = [];

        foreach ($activities as $activity) {
            $withDetails = $all->get($activity->subject_id, new Collection);
            $upToThen = $withDetails->where('id', '<=', $activity->id)->reverse();
            $fromThen = $withDetails->where('id', '>=', $activity->id);
            $now = $current->get($activity->subject_id);

            $at = fn (string $field, ?string $value): ?string => $this->firstValue($upToThen, $field, 'attributes')
                ?? $this->firstValue($fromThen, $field, 'old')
                ?? $value;

            $details[$activity->id] = [
                'name' => $at('name', $now?->name),
                'kind' => $this->isAboutItem($activity)
                    ? (string) __('Item')
                    : $at('kind', $now instanceof Location ? $now->kind->label() : null),
            ];
        }

        return $details;
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @param  'old'|'attributes'  $side
     */
    private function firstValue(Collection $activities, string $field, string $side): ?string
    {
        foreach ($activities as $activity) {
            $value = $this->value($activity, $field, $side);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }
}
