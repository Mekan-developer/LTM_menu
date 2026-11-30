<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Телефон гостя без регистрации: случайный ключ в зашифрованной cookie.
 * Заказ за столом общий (ссылку статуса видит каждый, кто сканировал QR),
 * поэтому менять позиции можно только с того телефона, с которого их заказали.
 * В базе хранится только хеш ключа.
 */
class GuestDevice
{
    private const COOKIE = 'guest_device';

    private const LIFETIME_MINUTES = 60 * 24 * 30;

    /** Хеш ключа этого телефона; null — с него ещё не заказывали. */
    public static function hash(Request $request): ?string
    {
        $key = $request->cookie(self::COOKIE);

        return is_string($key) && $key !== '' ? hash('sha256', $key) : null;
    }

    /** Ключ телефона: существующий или новый. Cookie продлевается при каждом заказе. */
    public static function issue(Request $request): Cookie
    {
        $key = $request->cookie(self::COOKIE);

        return cookie(self::COOKIE, is_string($key) && $key !== '' ? $key : Str::random(40), self::LIFETIME_MINUTES);
    }
}
