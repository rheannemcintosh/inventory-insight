<?php

namespace App\Http\Requests;

use App\Models\Location;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The same checks as creating a place, and that the kind can go inside the
 * location it is being added to.
 */
class StoreChildLocationRequest extends LocationRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['bail', 'required', 'string', Rule::in($this->parentLocation()->kind->containableKinds())],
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
            'kind.in' => __('That kind cannot go inside this location.'),
        ];
    }

    protected function parentLocation(): Location
    {
        /** @var Location */
        return $this->route('location');
    }

    protected function nameTakenMessage(): string
    {
        return __('That name is already used in this location.');
    }
}
