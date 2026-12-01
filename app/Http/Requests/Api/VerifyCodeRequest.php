<?php

namespace App\Http\Requests\Api;

/** Код из SMS и, при первом входе, имя клиента. */
class VerifyCodeRequest extends SendCodeRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'string', 'digits:'.config('sms.code.length')],
            'name' => ['nullable', 'string', 'max:120'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
