<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateItemQuantityRequest extends ItemRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'quantity' => $this->quantityRules(),
            'accurate_on' => $this->accurateOnRules(),
        ];
    }
}
