<?php

namespace App\Http\Requests\Guest;

use App\Enums\WaiterCallType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaiterCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // достаточно ссылки на заказ — она есть у тех, кто за столом
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(WaiterCallType::class)],
            'comment' => ['nullable', 'string', 'max:200'],
        ];
    }
}
