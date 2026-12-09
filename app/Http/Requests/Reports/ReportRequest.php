<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Старая закладка или ручная правка адреса (31 февраля, «abc»): неверная дата отбрасывается
     * и берётся период по умолчанию, а не перенаправление на предыдущую страницу с ошибкой.
     */
    protected function prepareForValidation(): void
    {
        $invalid = Validator::make($this->query(), $this->rules())->errors()->keys();

        if ($invalid !== []) {
            $this->query->replace(Arr::except($this->query(), $invalid));
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
