<?php

namespace App\Support;

/**
 * Ссылки для гостя, которые уходят в QR-коды и на печать (столы, отзыв на чеке).
 * Строятся от APP_URL, а не от адреса, по которому админ открыл страницу:
 * открыл админку как http://localhost на сервере — QR всё равно ведёт на адрес в сети ресторана.
 */
class GuestLink
{
    /** @param  array<string, mixed>|string  $parameters */
    public static function to(string $route, array|string $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($route, $parameters, false);
    }
}
