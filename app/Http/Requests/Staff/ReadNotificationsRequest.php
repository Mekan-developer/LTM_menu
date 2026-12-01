<?php

namespace App\Http\Requests\Staff;

use App\Enums\AdminSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Что отметить прочитанным: одно уведомление, раздел или всё. */
class ReadNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // каждый меняет только свои — это ограничивает сервис
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'uuid', 'required_without_all:section,all'],
            'section' => ['nullable', Rule::enum(AdminSection::class)],
            'all' => ['nullable', 'boolean'],
        ];
    }
}
