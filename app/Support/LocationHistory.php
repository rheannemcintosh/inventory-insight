<?php

namespace App\Support;

use App\Enums\LocationKind;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * The changes made to a location itself, including moves, and what was added
 * to, moved in or out of, or deleted from directly inside it. Other changes to
 * what is inside it are only in the history of the location that changed.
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
        $activities = $this->locationActivities($model)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $own) => $own
                    ->where('subject_id', $model->id)
                    ->where('event', 'updated'))
                ->orWhere(fn (Builder $arrived) => $arrived
                    ->whereIn('event', ['created', 'updated'])
                    ->where('attribute_changes->attributes->parent_id', $model->id))
                ->orWhere(fn (Builder $left) => $left
                    ->whereIn('event', ['updated', 'deleted'])
                    ->where('attribute_changes->old->parent_id', $model->id)))
            ->orderByDesc('id')
            ->get();

        $isInside = fn (Activity $activity): bool => (int) $activity->subject_id !== $model->id;
        $details = $this->detailsAtTheTime($model, $activities->filter($isInside));

        $entries = [];

        foreach ($activities as $activity) {
            $entries[] = $isInside($activity)
                ? $this->inside($activity, $model, $details[$activity->id])
                : $this->updated($activity);
        }

        return $entries;
    }

    /**
     * A kind shows as its name in the app. A move shows the names the two
     * locations had at the time, which were saved with it.
     */
    protected function value(Activity $activity, string $field, string $side): ?string
    {
        $value = parent::value($activity, $field, $side);

        return match ($field) {
            'kind' => LocationKind::tryFrom((string) $value)?->label() ?? $value,
            'parent_id' => $activity->properties['moved'][$side === 'old' ? 'from' : 'to'] ?? null,
            default => $value,
        };
    }

    /**
     * Every activity about any location of the same user, including ones that
     * have been deleted.
     *
     * @return Builder<Activity>
     */
    private function locationActivities(Location $location): Builder
    {
        return Activity::query()
            ->where('user_id', $location->user_id)
            ->where('subject_type', $location->getMorphClass());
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
        $event = match (true) {
            $activity->event === 'created' => 'added',
            $activity->event === 'deleted' => 'deleted',
            (int) parent::value($activity, 'parent_id', 'old') === $location->id => 'moved_out',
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
                    'moved_in' => $this->value($activity, 'parent_id', 'old'),
                    'moved_out' => $this->value($activity, 'parent_id', 'attributes'),
                    default => null,
                },
            ],
        ];
    }

    /**
     * The name and kind each location had when each activity happened. A move
     * is saved with only what changed, so they come from the last activity up to
     * then that has them. A location older than the activity log might not have
     * one, so then they come from what the next change replaced, or from the
     * location itself if they have never changed.
     *
     * @param  Collection<int, Activity>  $activities
     * @return array<int, array{name: string|null, kind: string|null}>
     */
    private function detailsAtTheTime(Location $location, Collection $activities): array
    {
        if ($activities->isEmpty()) {
            return [];
        }

        $ids = $activities->pluck('subject_id')->unique()->all();
        // Put in the query itself, as SQL Server limits how many bindings it can have.
        $locations = Location::query()->whereIntegerInRaw('id', $ids)->get()->keyBy('id');
        $all = $this->locationActivities($location)
            ->whereIntegerInRaw('subject_id', $ids)
            ->orderBy('id')
            ->get()
            ->groupBy('subject_id');

        $details = [];

        foreach ($activities as $activity) {
            $upToThen = $all[$activity->subject_id]->where('id', '<=', $activity->id)->reverse();
            $fromThen = $all[$activity->subject_id]->where('id', '>=', $activity->id);
            $now = $locations->get($activity->subject_id);

            $at = fn (string $field, ?string $current): ?string => $this->firstValue($upToThen, $field, 'attributes')
                ?? $this->firstValue($fromThen, $field, 'old')
                ?? $current;

            $details[$activity->id] = [
                'name' => $at('name', $now?->name),
                'kind' => $at('kind', $now?->kind->label()),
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
