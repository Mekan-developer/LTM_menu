<?php

namespace App\Http\Requests\Costing;

use App\Enums\ProductUnit;
use App\Models\Product;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // «1 234,50» → «1234.50»
        if (filled($this->input('price'))) {
            $this->merge(['price' => str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $this->input('price'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_tm' => ['required', 'string', 'max:120', $this->uniqueName('name_tm')],
            'name_ru' => ['required', 'string', 'max:120', $this->uniqueName('name_ru')],
            'unit' => ['required', Rule::enum(ProductUnit::class)],
            // Цена закупки за единицу (кг, л или шт), TMT.
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
        ];
    }

    /**
     * Два продукта «Мука» — на складе и в рецептах их не различить.
     * Регистр не важен: «мука» и «Мука» — одно и то же. Сравниваем в PHP: lower() в SQLite
     * не знает кириллицы, а справочник продуктов небольшой.
     */
    private function uniqueName(string $column): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($column): void {
            $current = $this->route('product');
            $currentId = $current instanceof Product ? $current->id : null;
            $needle = mb_strtolower(trim((string) $value));
            $taken = Product::query()
                ->when($currentId, fn ($q, int $id) => $q->whereKeyNot($id))
                ->pluck($column)
                ->contains(fn (string $name) => mb_strtolower(trim($name)) === $needle);

            if ($taken) {
                $fail(__('crm.costing.product_exists'));
            }
        };
    }
}
