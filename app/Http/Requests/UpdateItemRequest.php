<?php

namespace App\Http\Requests;

use App\Models\Item;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Only what the item is and how it gets used. A quantity or date sent as well
 * is ignored, so that correcting an item never makes an old quantity look as if
 * it was just checked.
 */
class UpdateItemRequest extends ItemRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Item $item */
        $item = $this->route('item');

        return [
            'name' => $this->nameRules($item->location, $item),
            'use' => $this->useRules(),
        ];
    }
}
