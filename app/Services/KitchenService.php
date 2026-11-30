<?php

namespace App\Services;

use App\Enums\OrderEventType;
use App\Enums\OrderItemStatus;
use App\Enums\Station;
use App\Events\KitchenBoardChanged;
use App\Events\WaiterAlert;
use App\Models\OrderItem;
use App\Repositories\OrderRepository;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Экран кухни (ТЗ 2.5): карточки заказов по цехам, «Готово» по блюду видит официант. */
class KitchenService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly Realtime $realtime,
        private readonly DeliveryService $deliveries,
        private readonly OrderHistory $history,
    ) {}

    /**
     * Карточка = одна отправка (batch) одного заказа в одном цехе.
     *
     * @return array<string, mixed>
     */
    public function board(Station $station): array
    {
        $queue = $this->orders->kitchenQueue($station);
        // Уже готовые блюда тех же карточек остаются на них зачёркнутыми, пока не готово всё.
        $done = $this->orders->kitchenDone($station, array_values($queue->pluck('order_id')->unique()->all()))
            ->groupBy(fn (OrderItem $i) => $i->order_id.'-'.$i->batch);

        $tickets = $queue
            ->groupBy(fn (OrderItem $i) => $i->order_id.'-'.$i->batch)
            ->map(function (Collection $items, string $key) use ($done) {
                /** @var OrderItem $first */
                $first = $items->first();

                return [
                    'key' => $first->order_id.'-'.$first->batch,
                    'order_id' => $first->order_id,
                    'batch' => $first->batch,
                    'table' => $first->order->table?->number,
                    'waiter' => $first->order->waiter?->name,
                    'source' => $first->order->source->value,
                    // Доставка и самовывоз: вместо стола — номер заказа (ТЗ 2.5).
                    'channel' => $first->order->channel->value,
                    'sent_at' => $items->min('sent_at')?->toIso8601String(),
                    'items' => $items->concat($done->get($key, []))->sortBy('id')->map(fn (OrderItem $i) => [
                        'id' => $i->id,
                        'qty' => $i->quantity,
                        'name_tm' => $i->name_tm,
                        'name_ru' => $i->name_ru,
                        'comment' => $i->comment,
                        'done' => $i->status !== OrderItemStatus::Sent,
                    ])->values()->all(),
                ];
            })
            ->sortBy('sent_at')
            ->values()
            ->all();

        $pickup = $this->orders->waitingPickup($station)
            ->groupBy(fn (OrderItem $i) => $i->order_id.'-'.$i->batch)
            ->map(fn (Collection $items) => [
                'key' => $items->first()->order_id.'-'.$items->first()->batch,
                'table' => $items->first()->order->table?->number,
                'order_id' => $items->first()->order_id,
                'channel' => $items->first()->order->channel->value,
                'ready_at' => $items->max('ready_at')?->toIso8601String(),
            ])
            ->values()
            ->all();

        return ['tickets' => $tickets, 'pickup' => $pickup];
    }

    /** Готовность отмечается по каждому блюду отдельно: что-то уже можно нести, остальное ещё готовится. */
    public function markReady(OrderItem $item): void
    {
        if (! $this->orders->markItemReady($item)) {
            throw ValidationException::withMessages(['item' => __('crm.order.batch_not_found')]);
        }

        $order = $item->order()->with('table')->firstOrFail();
        $this->history->record($order, OrderEventType::ItemReady, ['items' => OrderHistory::items([$item])]);
        $this->realtime->send(new KitchenBoardChanged([$item->station->value]));

        // Доставка: официанта не зовём, заказ становится «готов», когда готовы все позиции.
        if (! $order->isHall()) {
            $this->deliveries->kitchenReady($order);

            return;
        }

        $this->realtime->send(new WaiterAlert('ready', $order->id, $order->table?->number, $order->waiter_id, $item->batch));
        $this->realtime->hallOf($order);
    }
}
