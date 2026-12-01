<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\DeliveryService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

/** Настройки, которые приложению нужны до оформления заказа. */
class ConfigController extends Controller
{
    public function __invoke(SettingsService $settings, DeliveryService $deliveries): JsonResponse
    {
        return response()->json([
            'restaurant_name' => $settings->get('restaurant_name'),
            'phone' => $settings->get('restaurant_phone') ?: null,
            'delivery' => [
                'enabled' => (bool) $settings->get('online_delivery'),
                'fee' => (int) $settings->get('delivery_fee'),
                'open_from' => $settings->get('delivery_open_from') ?: null,
                'open_until' => $settings->get('delivery_open_until') ?: null,
                'is_open' => $deliveries->isOpenNow(),
            ],
            'payment_methods' => [PaymentMethod::Cash->value, PaymentMethod::Card->value],
            // Все суммы — целые числа в тенге: 100 = 1 TMT.
            'currency' => ['code' => 'TMT', 'minor_units' => 100],
            'sms_code' => [
                'length' => config('sms.code.length'),
                'resend_seconds' => config('sms.code.resend_seconds'),
            ],
        ]);
    }
}
