<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * The changes made to something, from its activity log, as people read them.
 *
 * @template TModel of Model
 *
 * @phpstan-type HistoryChange array{field: string, label: string, old: string|null, new: string|null}
 * @phpstan-type HistoryEntry array{key: string, event: 'created'|'updated', at: string, changes: list<HistoryChange>}
 */
abstract class History
{
    /**
     * The fields shown in a change, in the order the form has them, with the
     * names the app uses for them.
     *
     * @return array<string, string>
     */
    abstract protected function labels(): array;

    /**
     * Each change made to the model, newest first, with the old and new values
     * of only the fields that changed. It always ends with when the model was
     * created, which comes from the model itself because it could be older than
     * the activity log. Dates are in UTC, as in Timestamps.
     *
     * @param  TModel  $model
     * @return list<HistoryEntry>
     */
    public function of(Model $model): array
    {
        $entries = [];

        $activities = Activity::query()
            ->whereMorphedTo('subject', $model)
            ->where('event', 'updated')
            ->orderByDesc('id')
            ->get();

        foreach ($activities as $activity) {
            $entries[] = [
                'key' => 'activity-'.$activity->id,
                'event' => 'updated',
                'at' => (string) $activity->created_at?->toJSON(),
                'changes' => $this->changes($activity),
            ];
        }

        $createdAt = $model->getAttribute('created_at');

        if ($createdAt !== null) {
            $entries[] = ['key' => 'created', 'event' => 'created', 'at' => $createdAt->toJSON(), 'changes' => []];
        }

        return $entries;
    }

    /**
     * The value a field had before or after a change, as the app shows it, or
     * null when it had none.
     *
     * @param  'old'|'attributes'  $side
     */
    protected function value(Activity $activity, string $field, string $side): ?string
    {
        $value = $activity->attribute_changes[$side][$field] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return list<HistoryChange>
     */
    private function changes(Activity $activity): array
    {
        $changes = [];

        foreach ($this->labels() as $field => $label) {
            if (array_key_exists($field, $activity->attribute_changes['attributes'] ?? [])) {
                $changes[] = [
                    'field' => $field,
                    'label' => $label,
                    'old' => $this->value($activity, $field, 'old'),
                    'new' => $this->value($activity, $field, 'attributes'),
                ];
            }
        }

        return $changes;
    }
}
