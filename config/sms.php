<?php

// SMS отправляются через телефон Заказчика с программой-шлюзом (ТЗ 3.2).
return [
    // log — код пишется в лог (только для разработки); android — программа SMSGate на телефоне, режим Local Server.
    'driver' => env('SMS_DRIVER', 'log'),

    'android' => [
        'url' => env('SMS_GATEWAY_URL'), // например http://192.168.1.50:8080
        'username' => env('SMS_GATEWAY_USERNAME'),
        'password' => env('SMS_GATEWAY_PASSWORD'),
        'timeout' => (int) env('SMS_GATEWAY_TIMEOUT', 10),
    ],

    // Код входа клиента в приложении.
    'code' => [
        'length' => 5,
        'ttl_minutes' => 5,
        'resend_seconds' => 60,
        'max_attempts' => 5,
        'daily_per_phone' => 5,
        'hourly_per_ip' => (int) env('SMS_HOURLY_PER_IP', 30),
        // Не больше 200 SMS в час на всю систему, чтобы оператор не заблокировал SIM (ТЗ 3.2).
        'hourly_total' => (int) env('SMS_HOURLY_TOTAL', 200),
    ],
];
