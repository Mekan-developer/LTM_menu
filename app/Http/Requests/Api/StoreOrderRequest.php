<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Deliveries\PublicDeliveryRequest;

/** Заказ из приложения: те же правила, что на странице /delivery, плюс поля приложения. */
class StoreOrderRequest extends PublicDeliveryRequest
{
    /** Телефон берётся только из токена — проверенный по SMS, что бы ни прислало приложение. */
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => $this->user('app')->phone]);

        parent::prepareForValidation();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'request_id' => ['required', 'uuid'],
            'entrance' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:10'],
            'apartment' => ['nullable', 'string', 'max:20'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'change_from' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ];
    }
}
