<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Only the date is asked for, so that confirming a quantity can never change it.
 */
class ConfirmItemRequest extends ItemRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['accurate_on' => $this->accurateOnRules()];
    }

    /**
     * The user did not pick the date, so it can only be wrong on their device.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'accurate_on.before_or_equal' => __('The date on your device is in the future. Please correct it and try again.'),
        ];
    }
}
