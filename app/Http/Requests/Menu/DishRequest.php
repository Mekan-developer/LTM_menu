<?php

namespace App\Http\Requests\Menu;

use App\Enums\DishKind;
use App\Enums\Station;
use App\Models\Dish;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DishRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // «1 234,50» → «1234.50»
        foreach (['price', 'sale_price'] as $key) {
            if (filled($this->input($key))) {
                $this->merge([$key => str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $this->input($key))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name_tm' => ['required', 'string', 'max:160'],
            'name_ru' => ['required', 'string', 'max:160'],
            'description_tm' => ['nullable', 'string', 'max:1000'],
            'description_ru' => ['nullable', 'string', 'max:1000'],
            'weight' => ['nullable', 'string', 'max:40'],
            'kind' => ['required', Rule::enum(DishKind::class)],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            // Акция: цена ниже обычной; период необязателен (пусто — без ограничения).
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'sale_from' => ['nullable', 'date_format:Y-m-d'],
            'sale_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:sale_from'],
            'station' => ['required', Rule::enum(Station::class)],
            'is_active' => ['boolean'],
            // Новые фото, удаляемые и порядок: «id» сохранённого фото или «new:номер» нового.
            'photos' => ['nullable', 'array', 'max:'.Dish::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'removed_photos' => ['nullable', 'array'],
            'removed_photos.*' => ['integer'],
            'photo_order' => ['nullable', 'array', 'max:'.Dish::MAX_PHOTOS * 2],
            'photo_order.*' => ['string', 'regex:/^(new:)?\d+$/'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['photos', 'removed_photos', 'removed_photos.*'])) {
                    return;
                }

                $dish = $this->route('dish');
                $kept = $dish instanceof Dish ? $dish->photos()->whereKeyNot($this->removedPhotoIds())->count() : 0;

                if ($kept + count($this->newPhotos()) > Dish::MAX_PHOTOS) {
                    $validator->errors()->add('photos', __('crm.dish_photos.too_many', ['max' => Dish::MAX_PHOTOS]));
                }
            },
        ];
    }

    /** @return array<int, UploadedFile> ключ — номер из «new:номер» */
    public function newPhotos(): array
    {
        return Arr::wrap($this->file('photos'));
    }

    /** @return list<int> */
    public function removedPhotoIds(): array
    {
        return array_values(array_map(intval(...), Arr::wrap($this->input('removed_photos'))));
    }

    /** @return list<string> */
    public function photoOrder(): array
    {
        return array_values(array_map(strval(...), Arr::wrap($this->input('photo_order'))));
    }

    /** @return array<string, mixed> */
    public function dishData(): array
    {
        return $this->safe()->except(['photos', 'removed_photos', 'photo_order']);
    }
}
