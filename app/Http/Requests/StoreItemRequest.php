<?php

namespace App\Http\Requests;

use App\Models\Location;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreItemRequest extends ItemRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Location $location */
        $location = $this->route('location');

        return [
            'name' => $this->nameRules($location),
            'use' => $this->useRules(),
            'quantity' => $this->quantityRules(),
            'accurate_on' => $this->accurateOnRules(),
        ];
    }
}
