<?php

namespace App\Services;

use App\Enums\OrderEventType;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\User;

/** История заказа: чтобы потом было видно, кто поменял статус, отменил или удалил. */
class OrderHistory
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  User|null  $user  по умолчанию — вошедший сотрудник
     * @param  bool  $byGuest  действие гостя: сотрудника не приписываем, даже если он вошёл в этом браузере
     */
    public function record(Order $order, OrderEventType $type, array $payload = [], ?User $user = null, bool $byGuest = false): void
    {
        OrderEvent::query()->create([
            'order_id' => $order->id,
            'user_id' => $byGuest ? null : ($user ?? auth()->user())?->getKey(),
            'by_guest' => $byGuest,
            'type' => $type,
            'payload' => $payload ?: null,
        ]);
    }

    /**
     * Блюда для строки истории — снимок названий на оба языка.
     *
     * @param  iterable<OrderItem>  $items
     * @return list<array{qty: int, name_tm: string, name_ru: string}>
     */
    public static function items(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = ['qty' => $item->quantity, 'name_tm' => $item->name_tm, 'name_ru' => $item->name_ru];
        }

        return $lines;
    }
}
