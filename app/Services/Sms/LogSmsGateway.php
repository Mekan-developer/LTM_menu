<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Телефон-шлюз не подключён: SMS никуда не уходит, код виден сотруднику в «Настройках».
 * При разработке SMS пишется и в лог; на сервере — нет, чтобы коды входа не оставались в логах.
 */
class LogSmsGateway implements SmsGateway
{
    public function __construct(private readonly bool $production = false) {}

    public function deliversToPhone(): bool
    {
        return false;
    }

    public function send(string $phone, string $text, int $ttlSeconds): void
    {
        if (! $this->production) {
            Log::info("SMS на {$phone}: {$text}");
        }
    }
}
