<?php

namespace App\Services\Sms;

/** Отправка одной SMS. Устройство выбирается настройкой sms.driver. */
interface SmsGateway
{
    /** Подключён ли телефон-шлюз. Если нет, код клиенту передаёт сотрудник из «Настроек». */
    public function deliversToPhone(): bool;

    /**
     * @param  int  $ttlSeconds  если телефон не успел отправить за это время, сообщение уже не нужно
     *
     * @throws \Throwable сообщение не принято к отправке
     */
    public function send(string $phone, string $text, int $ttlSeconds): void;
}
