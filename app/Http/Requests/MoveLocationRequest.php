<?php

namespace App\Http\Requests;

use App\Exceptions\InvalidLocationPlacement;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Checks that a location can go inside the one it is being moved to.
 */
class MoveLocationRequest extends FormRequest
{
    private ?Location $newParent = null;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['bail', 'required', 'integer', $this->canHoldTheLocation(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.required' => __('Please choose where to move it to.'),
            'parent_id.integer' => __('Please choose where to move it to again.'),
        ];
    }

    /**
     * The location it is being moved to, once that has been checked.
     */
    public function newParent(): Location
    {
        return $this->newParent ?? throw new ModelNotFoundException;
    }

    /**
     * Run the save, explaining anything that changed after it was checked, such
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
            throw ValidationException::withMessages(['parent_id' => $this->nameTakenMessage()]);
        } catch (InvalidLocationPlacement) {
            throw ValidationException::withMessages(['parent_id' => $this->doesNotFitMessage()]);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['parent_id' => $this->notFoundMessage()]);
        }
    }

    /**
     * Another user's location gets the same answer as one that has been
     * deleted, so nobody can tell that it exists.
     */
    private function canHoldTheLocation(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Location $location */
        $location = $this->route('location');
        $parent = $this->user()->locations()->find((int) $value);

        if ($parent === null) {
            $fail($this->notFoundMessage());
        } elseif (! $parent->kind->canContain($location->kind)) {
            $fail($this->doesNotFitMessage());
        } elseif ($parent->id === $location->parent_id) {
            $fail(__('It is already in that location.'));
        } elseif ($parent->children()->where('name', $location->name)->exists()) {
            $fail($this->nameTakenMessage());
        } else {
            $this->newParent = $parent;
        }
    }

    private function nameTakenMessage(): string
    {
        return __('That name is already used in that location.');
    }

    private function doesNotFitMessage(): string
    {
        return __('It cannot go inside that location. Please choose another.');
    }

    private function notFoundMessage(): string
    {
        return __('That location can\'t be found. It may have been deleted. Please choose another.');
    }
}
