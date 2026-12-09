<?php

// Значения по умолчанию для настроек. Действующие значения хранятся в таблице settings
// и меняются в админке пользователем с правом «Настройки».
return [
    'defaults' => [
        'restaurant_name' => env('RESTAURANT_NAME', 'Restoran'),
        'discount_limit_k' => 10,          // разовая скидка до K % — право «Скидка до K %»
        'qr_confirmation' => true,         // QR-заказ ждёт подтверждения официанта
        'kitchen_warn_minutes' => 10,      // карточка на кухне становится охристой
        'kitchen_late_minutes' => 20,      // карточка становится красной
        'shared_idle_seconds' => 60,       // выход с общего планшета при бездействии
        'reviews_enabled' => true,         // ссылка на отзыв после оплаты (ТЗ 2.9)
        'booking_minutes' => 120,          // бронь занимает стол на 2 часа (ТЗ 2.2)
        'booking_reserve_before' => 60,    // за час до брони стол на схеме «забронирован»
        'online_booking' => true,          // гость может бронировать на странице /book
        'delivery_fee' => 1500,            // стоимость доставки в тенге (15 TMT), меняется в заказе (ТЗ 2.6)
        'online_delivery' => true,         // гость может заказать доставку / самовывоз на странице /delivery и в приложении
        'delivery_open_from' => '',        // часы приёма заказов от клиентов («10:00»–«22:00»); пусто — круглосуточно
        'delivery_open_until' => '',
        'restaurant_phone' => '',          // телефон ресторана, показывается в приложении клиента
        'bonus_enabled' => false,          // бонусная программа (ТЗ 2.8); выключена — блок бонусов скрыт, балансы сохраняются
        'bonus_accrual_percent' => 5,      // N %: начисление с суммы, оплаченной деньгами
        'bonus_max_spend_percent' => 50,   // M %: списать бонусами не больше M % счёта
        'shift_clock_required' => false,   // официант и курьер получают столы и заказы только после отметки прихода (ТЗ 2.12)
        'shift_grace_minutes' => 5,        // опоздание и ранний уход — больше этого порога
    ],

    // Сколько дней удалённый заказ лежит в корзине до окончательного удаления.
    'trash_days' => 30,

    'auth' => [
        'max_attempts' => 5,
        'lock_minutes' => 15,
    ],

    'photo' => [
        'max_side' => 1200,   // большое фото: длинная сторона
        'thumb_side' => 400,  // квадратное превью для списков и корзины
        'webp_quality' => 78,
    ],

    // Резервные копии БД (ТЗ 3.1): раз в сутки, хранятся 14 последних.
    // На продакшене BACKUP_PATH — отдельный диск (см. docker-compose.prod.yml).
    'backup' => [
        'path' => env('BACKUP_PATH', storage_path('app/backups')),
        'keep' => (int) env('BACKUP_KEEP', 14),
        'at' => env('BACKUP_AT', '03:00'),
        'connection' => env('BACKUP_CONNECTION'), // пусто — основное подключение
        'stale_hours' => 26, // копия старше — предупреждение в настройках
    ],

    // Подсказка для владельца при первом запуске (см. OwnerSeeder).
    'owner' => [
        'login' => env('OWNER_LOGIN', 'owner'),
        'password' => env('OWNER_PASSWORD', 'change-me-now'),
    ],
];
