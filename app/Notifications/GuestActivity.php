<?php

namespace App\Notifications;

use App\Enums\GuestEventType;
use Illuminate\Notifications\Notification;

/** Запись в колокольчике сотрудника. Текст собирается на его языке уже в браузере. */
class GuestActivity extends Notification
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly GuestEventType $type,
        public readonly array $data,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type->value;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
