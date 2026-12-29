<?php

namespace App\Http\Requests;

use App\Exceptions\InvalidLocationPlacement;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The checks on a location's name and description, shared by every form that
 * saves one.
 */
abstract class LocationRequest extends FormRequest
{
    private const NAME_MAX_LENGTH = 100;

    private const DESCRIPTION_MAX_LENGTH = 255;

    /**
     * The location being saved into, or null for a place.
     */
    abstract protected function parentLocation(): ?Location;

    /**
     * The location being changed, whose own name is not a duplicate, or null
     * when creating one.
     */
    protected function ignoredLocation(): ?Location
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The database ignores upper and lower case when it compares names.
            'name' => [
                'bail',
                'required',
                'string',
                $this->fitsColumn(self::NAME_MAX_LENGTH, __('The name cannot be longer than 100 characters.')),
                Rule::unique(Location::class)
                    ->where('user_id', $this->user()->id)
                    ->where('parent_id', $this->parentLocation()?->id)
                    ->ignore($this->ignoredLocation()?->id),
            ],
            'description' => [
                'nullable',
                'string',
                $this->fitsColumn(self::DESCRIPTION_MAX_LENGTH, __('The description cannot be longer than 255 characters.')),
            ],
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
        ];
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
            throw ValidationException::withMessages(['name' => $this->nameTakenMessage()]);
        } catch (InvalidLocationPlacement) {
            throw ValidationException::withMessages(['kind' => __('That kind no longer fits here. Please choose another.')]);
        }
    }

    protected function nameTakenMessage(): string
    {
        return __('You already have a place with that name.');
    }

    /**
     * Fail when the value could not be stored in its column, because it is not
     * valid text or is too long. SQL Server counts most emoji as two characters,
     * which the `max` rule does not.
     */
    private function fitsColumn(int $max, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max, $message): void {
            if (! is_string($value)) {
                return;
            }

            if (! mb_check_encoding($value, 'UTF-8')) {
                $fail(__('That contains characters that cannot be saved.'));
            } elseif (strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) / 2 > $max) {
                $fail($message);
            }
        };
    }
}
