<?php

namespace App\Enums;

enum OrderSource: string
{
    case Waiter = 'waiter';
    case Qr = 'qr';
    case Booking = 'booking'; // заказ открыт по брони, когда гость пришёл (ТЗ 2.2)
    case Online = 'online';   // доставка / самовывоз со страницы для гостей (ТЗ 2.6)
    case Phone = 'phone';     // доставка / самовывоз, принятые по звонку
    case App = 'app';         // доставка / самовывоз из мобильного приложения клиента

    /** Заказ оформил сам клиент: цены сверяются, а до кухни администратор подтверждает его звонком. */
    public function isFromGuest(): bool
    {
        return $this === self::Online || $this === self::App;
    }
}
