<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Android-телефон с программой SMSGate («SMS Gateway for Android») в режиме Local Server:
 * POST /message с Basic-авторизацией. Интернет не нужен, телефон и сервер — в одной сети.
 * Документация: https://docs.sms-gate.app/
 */
class AndroidSmsGateway implements SmsGateway
{
    public function __construct(
        private readonly ?string $url,
        private readonly ?string $username,
        private readonly ?string $password,
        private readonly int $timeout = 10,
    ) {}

    public function deliversToPhone(): bool
    {
        return filled($this->url) && filled($this->username) && filled($this->password);
    }

    public function send(string $phone, string $text, int $ttlSeconds): void
    {
        if (! $this->deliversToPhone()) {
            throw new RuntimeException('SMS-шлюз не настроен: задайте SMS_GATEWAY_URL, SMS_GATEWAY_USERNAME и SMS_GATEWAY_PASSWORD.');
        }

        Http::baseUrl(rtrim((string) $this->url, '/'))
            ->withBasicAuth((string) $this->username, (string) $this->password)
            ->timeout($this->timeout)
            ->connectTimeout(5)
            ->acceptJson()
            ->post('/message', [
                'textMessage' => ['text' => $text],
                'phoneNumbers' => [$phone],
                'ttl' => $ttlSeconds,
            ])
            ->throw();
    }
}
