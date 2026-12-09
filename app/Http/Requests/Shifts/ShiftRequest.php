<?php

namespace App\Http\Requests\Shifts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Смена: сотрудник, дата, начало и конец (конец раньше начала — ночная смена). */
class ShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Смены ставятся только работающим сотрудникам.
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'different:start'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }
}
