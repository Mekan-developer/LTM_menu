<?php

namespace App\Repositories;

use App\Enums\DeliveryStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\Station;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OrderRepository
{
    public function activeForTableLocked(DiningTable $table): ?Order
    {
        return Order::query()
            ->where('dining_table_id', $table->id)
            ->whereIn('status', OrderStatus::activeValues())
            ->lockForUpdate()
            ->first();
    }

    /** Активный заказ стола, в котором есть позиции, заказанные с этого телефона. */
    public function activeForTableByGuest(DiningTable $table, string $guestKey): ?Order
    {
        return Order::query()
            ->where('dining_table_id', $table->id)
            ->whereIn('status', OrderStatus::activeValues())
            ->whereHas('items', fn (Builder $q) => $q->where('guest_key', $guestKey)
                ->where('status', '!=', OrderItemStatus::Removed->value))
            ->first();
    }

    /**
     * Позиции этого телефона, которые официант ещё не принял, — их гость может менять.
     *
     * @return Collection<int, OrderItem>
     */
    public function pendingOfGuest(Order $order, string $guestKey): Collection
    {
        return $order->items()
            ->where('guest_key', $guestKey)
            ->where('status', OrderItemStatus::Pending->value)
            ->orderBy('batch')->orderBy('id')
            ->get();
    }

    /** Блокирует строку заказа до конца транзакции: гость и официант меняют позиции по очереди. */
    public function lock(Order $order): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($order->id);
    }

    /** @return list<int> */
    public function activeTableIds(): array
    {
        return array_values(Order::query()->whereIn('status', OrderStatus::activeValues())
            ->whereNotNull('dining_table_id')
            ->pluck('dining_table_id')->map(fn ($id) => (int) $id)->all());
    }

    public function findByPublicToken(string $token): ?Order
    {
        return Order::query()->where('public_token', $token)->first();
    }

    /**
     * Активные заказы для экрана официанта: свои + неназначенные QR. С правом передачи — все.
     *
     * @return Collection<int, Order>
     */
    public function activeForWaiter(User $waiter, bool $seeAll): Collection
    {
        return Order::query()
            ->whereIn('status', OrderStatus::activeValues())
            ->where('channel', OrderChannel::Hall->value) // доставка и самовывоз — не официанту
            ->when(! $seeAll, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('waiter_id', $waiter->id)
                ->orWhereNull('waiter_id')))
            ->with(['table', 'waiter:id,name', 'openCalls', 'items' => fn ($q) => $q->where('status', '!=', OrderItemStatus::Removed->value)])
            ->orderBy('opened_at')
            ->get();
    }

    /**
     * Активные заказы для кассы: «просят счёт» первыми. Из доставки — только готовый самовывоз:
     * гость платит при выдаче; доставку оплачивает курьер (ТЗ 2.6).
     *
     * @return Collection<int, Order>
     */
    public function activeForCashier(): Collection
    {
        return Order::query()
            ->whereIn('status', OrderStatus::activeValues())
            ->where(fn (Builder $q) => $q->where('channel', OrderChannel::Hall->value)
                ->orWhere(fn (Builder $p) => $p->where('channel', OrderChannel::Pickup->value)
                    ->whereHas('delivery', fn (Builder $d) => $d->where('status', DeliveryStatus::Ready->value))))
            ->with(['table', 'waiter:id,name', 'delivery'])
            ->orderByRaw('case when status = ? then 0 else 1 end', [OrderStatus::BillRequested->value])
            ->orderBy('bill_requested_at')
            ->orderBy('opened_at')
            ->get();
    }

    public function loadForScreen(Order $order): Order
    {
        return $order->load([
            'table', 'waiter:id,name', 'activePayment', 'delivery', 'guest:id,name,phone,bonus_balance', 'openCalls',
            'items' => fn ($q) => $q->orderBy('batch')->orderBy('id'),
        ]);
    }

    /**
     * Позиции на кухне для цеха: отправлены, ещё не готовы.
     *
     * @return Collection<int, OrderItem>
     */
    public function kitchenQueue(Station $station): Collection
    {
        return OrderItem::query()
            ->where('station', $station->value)
            ->where('status', OrderItemStatus::Sent->value)
            ->with(['order:id,dining_table_id,waiter_id,source,channel', 'order.table:id,number', 'order.waiter:id,name'])
            ->orderBy('sent_at')
            ->get();
    }

    /**
     * Уже приготовленные позиции заказов, у которых ещё что-то в работе.
     *
     * @param  list<int>  $orderIds
     * @return Collection<int, OrderItem>
     */
    public function kitchenDone(Station $station, array $orderIds): Collection
    {
        return OrderItem::query()
            ->where('station', $station->value)
            ->whereIn('order_id', $orderIds)
            ->whereIn('status', [OrderItemStatus::Ready->value, OrderItemStatus::Served->value])
            ->get();
    }

    /** false — позиция уже не в работе (готова или удалена): двойное нажатие ничего не меняет. */
    public function markItemReady(OrderItem $item): bool
    {
        return OrderItem::query()
            ->whereKey($item->id)
            ->where('status', OrderItemStatus::Sent->value)
            ->update(['status' => OrderItemStatus::Ready->value, 'ready_at' => now()]) > 0;
    }

    /**
     * Готово, но ещё не подано — нижняя строка экрана кухни.
     *
     * @return Collection<int, OrderItem>
     */
    public function waitingPickup(Station $station): Collection
    {
        return OrderItem::query()
            ->where('station', $station->value)
            ->where('status', OrderItemStatus::Ready->value)
            ->where('ready_at', '>=', now()->subHour())
            // Оплаченный стол «Подано» уже не отметит — иначе он час висел бы в нижней строке.
            ->whereHas('order', fn ($q) => $q->whereIn('status', OrderStatus::activeValues()))
            ->with(['order:id,dining_table_id,channel', 'order.table:id,number'])
            ->orderBy('ready_at')
            ->get();
    }

    /** @return Collection<int, OrderItem> */
    public function itemsOfBatch(Order $order, int $batch, OrderItemStatus $status): Collection
    {
        return $order->items()
            ->where('batch', $batch)
            ->where('status', $status->value)
            ->get();
    }
}
