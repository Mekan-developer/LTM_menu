<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** Фильтры журнала действий. Неверный фильтр (старая закладка, ручная правка адреса) просто не применяется. */
class ActionLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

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
            'action' => ['nullable', 'string', 'max:64'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'cursor' => ['nullable', 'string'],
        ];
    }

    /**
     * Перепутанные «с» и «по» меняются местами.
     *
     * @return array{action: ?string, user: ?int, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $from = $this->validated('from');
        $to = $this->validated('to');

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'action' => $this->validated('action') ?: null,
            'user' => $this->filled('user') ? (int) $this->validated('user') : null,
            'from' => $from,
            'to' => $to,
        ];
    }
}
