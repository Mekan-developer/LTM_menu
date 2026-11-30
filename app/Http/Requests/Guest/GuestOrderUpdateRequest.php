<?php

namespace App\Http\Requests\Guest;

use Illuminate\Foundation\Http\FormRequest;

/** Гость меняет свои позиции до подтверждения официантом. Количество 0 — убрать позицию. */
class GuestOrderUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // право на позиции проверяет сервис по cookie телефона
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:30'],
            'comment' => ['nullable', 'string', 'max:250'],
        ];
    }
}
