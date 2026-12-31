<?php

namespace App\Http\Requests;

use App\Models\Item;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Checks that an item can go in the location it is being moved to.
 */
class MoveItemRequest extends FormRequest
{
    private ?Location $newLocation = null;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['bail', 'required', 'integer', $this->canHoldTheItem(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'location_id.required' => __('Please choose where to move it to.'),
            'location_id.integer' => __('Please choose where to move it to again.'),
        ];
    }

    /**
     * The location it is being moved to, once that has been checked.
     */
    public function newLocation(): Location
    {
        return $this->newLocation ?? throw new ModelNotFoundException;
    }

    /**
     * Run the save, explaining anything that changed after it was checked, such
     * as by a double click or a second tab, in the same way as any other
     * mistake. If the item itself has gone, there is nothing left to correct,
     * so that is a page that cannot be found.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    public function saveOrExplain(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['location_id' => $this->nameTakenMessage()]);
        } catch (ModelNotFoundException $exception) {
            if ($exception->getModel() === Item::class) {
                throw $exception;
            }

            throw ValidationException::withMessages(['location_id' => $this->notFoundMessage()]);
        }
    }

    /**
     * Another user's location gets the same answer as one that has been
     * deleted, so nobody can tell that it exists.
     */
    private function canHoldTheItem(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Item $item */
        $item = $this->route('item');
        $location = $this->user()->locations()->find((int) $value);

        if ($location === null) {
            $fail($this->notFoundMessage());
        } elseif ($location->id === $item->location_id) {
            $fail(__('It is already in that location.'));
        } elseif ($location->items()->where('name', $item->name)->exists()) {
            $fail($this->nameTakenMessage());
        } else {
            $this->newLocation = $location;
        }
    }

    private function nameTakenMessage(): string
    {
        return __('There is already an item with that name in that location.');
    }

    private function notFoundMessage(): string
    {
        return __('That location can\'t be found. It may have been deleted. Please choose another.');
    }
}
