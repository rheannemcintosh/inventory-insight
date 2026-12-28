<?php

namespace App\Http\Requests;

use App\Enums\LocationKind;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The same checks as creating a location, and that a new kind fits both where
 * the location is and what is inside it. A place is always a place and a room
 * always a room, so a kind sent for one is ignored.
 */
class UpdateLocationRequest extends LocationRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $location = $this->ignoredLocation();

        if ($location->hasFixedKind()) {
            return parent::rules();
        }

        return [
            'kind' => [
                'bail',
                'required',
                'string',
                Rule::in($location->kindsThatFitWhereItIs()),
                $this->canHoldWhatIsInside(...),
            ],
            ...parent::rules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'kind.required' => __('Please choose a kind.'),
            'kind.string' => __('Please choose a kind again.'),
            'kind.in' => __('That kind cannot go where this location is.'),
        ];
    }

    protected function parentLocation(): ?Location
    {
        return $this->ignoredLocation()->parent;
    }

    protected function ignoredLocation(): Location
    {
        /** @var Location */
        return $this->route('location');
    }

    protected function nameTakenMessage(): string
    {
        return $this->parentLocation() === null
            ? parent::nameTakenMessage()
            : __('That name is already used in this location.');
    }

    private function canHoldWhatIsInside(string $attribute, string $value, Closure $fail): void
    {
        if (! in_array(LocationKind::from($value), $this->ignoredLocation()->possibleKinds(), true)) {
            $fail(__('That kind cannot hold what is already inside this location.'));
        }
    }
}
