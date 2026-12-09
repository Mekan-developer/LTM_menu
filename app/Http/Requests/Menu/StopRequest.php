<?php

namespace App\Http\Requests\Menu;

use App\Enums\StopMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['dish', 'category'])],
            'id' => ['required', 'integer'],
            'mode' => ['required', Rule::enum(StopMode::class)],
            'until' => ['nullable', 'required_if:mode,until_time', 'date', 'after:now'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['until.after' => __('crm.stop.until_past')];
    }
}
