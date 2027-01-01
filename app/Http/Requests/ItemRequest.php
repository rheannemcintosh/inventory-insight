<?php

namespace App\Http\Requests;

use App\Concerns\FitsColumn;
use App\Enums\ItemUse;
use App\Models\Item;
use App\Models\Location;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The checks on each of an item's details, for the forms that save one to
 * choose from.
 */
abstract class ItemRequest extends FormRequest
{
    use FitsColumn;

    private const NAME_MAX_LENGTH = 100;

    // Far more than anyone would count, and well within what the database can
    // hold.
    private const QUANTITY_MAX = 1_000_000;

    // Dates before this are only ever typing mistakes, and the database cannot
    // hold the very earliest.
    private const EARLIEST_DATE = '1900-01-01';

    /**
     * @param  Location  $location  The location the item is being saved in.
     * @param  Item|null  $ignored  The item being changed, whose own name is not a duplicate.
     * @return array<mixed>
     */
    protected function nameRules(Location $location, ?Item $ignored = null): array
    {
        return [
            'bail',
            'required',
            'string',
            $this->fitsColumn(self::NAME_MAX_LENGTH, __('The name cannot be longer than 100 characters.')),
            // The database ignores upper and lower case when it compares names.
            Rule::unique(Item::class, 'name')
                ->where('location_id', $location->id)
                ->ignore($ignored?->id),
        ];
    }

    /**
     * @return array<mixed>
     */
    protected function useRules(): array
    {
        return ['bail', 'required', 'string', Rule::enum(ItemUse::class)];
    }

    /**
     * Only digits, since the `integer` rule gives a number too big for PHP the
     * same answer as one that is not whole.
     *
     * @return array<mixed>
     */
    protected function quantityRules(): array
    {
        return ['bail', 'required', 'regex:/^[0-9]+$/D', 'numeric', 'max:'.self::QUANTITY_MAX];
    }

    /**
     * Today is whatever day it is on the user's device, which can be ahead of
     * the server. So this allows up to the latest date it is anywhere, which is
     * 14 hours ahead of UTC, and the form stops at the device's own today.
     *
     * @return array<mixed>
     */
    protected function accurateOnRules(): array
    {
        return [
            'bail',
            'required',
            'date_format:Y-m-d',
            'after_or_equal:'.self::EARLIEST_DATE,
            'before_or_equal:'.now('+14:00')->toDateString(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter a name.'),
            'name.unique' => $this->nameTakenMessage(),
            'use.required' => __('Please choose a type of use.'),
            'use' => __('Please choose a type of use again.'),
            'quantity.required' => __('Please enter a quantity.'),
            'quantity.max' => __('The quantity cannot be more than 1,000,000.'),
            'quantity' => __('The quantity must be a whole number, 0 or more.'),
            'accurate_on.required' => __('Please enter a date.'),
            'accurate_on.before_or_equal' => __('The date cannot be in the future.'),
            'accurate_on' => __('Please enter a valid date.'),
        ];
    }

    /**
     * Run the save, explaining a name that was taken after it was checked, such
     * as by a double click or a second tab, in the same way as any other mistake.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     */
    public function saveOrExplain(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => $this->nameTakenMessage()]);
        }
    }

    protected function nameTakenMessage(): string
    {
        return __('There is already an item with that name in this location.');
    }
}
