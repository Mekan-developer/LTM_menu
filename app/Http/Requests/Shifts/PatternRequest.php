<?php

namespace App\Http\Requests\Shifts;

use App\Enums\ShiftRepeat;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Заполнить график сразу на период до трёх месяцев: все, нечётные, чётные дни, дни недели или цикл 2/2, 5/2… */
class PatternRequest extends FormRequest
{
    private const MAX_MONTHS = 3;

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
            'rule' => ['required', Rule::enum(ShiftRepeat::class)],
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'weekdays' => ['exclude_unless:rule,weekdays', 'required', 'array'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'work' => ['exclude_unless:rule,cycle', 'required', 'integer', 'min:1', 'max:14'],
            'off' => ['exclude_unless:rule,cycle', 'required', 'integer', 'min:0', 'max:14'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'different:start'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['weekdays.required' => __('crm.shifts.pick_weekdays')];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'until'])) {
                    return;
                }

                $last = CarbonImmutable::parse($this->string('from')->toString())->addMonthsNoOverflow(self::MAX_MONTHS)->subDay();

                if (CarbonImmutable::parse($this->string('until')->toString())->greaterThan($last)) {
                    $validator->errors()->add('until', __('crm.shifts.too_long'));
                }
            },
        ];
    }
}
