<?php

namespace App\Services;

use App\Enums\GuestEventType;
use App\Enums\OrderEventType;
use App\Enums\OrderItemStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Events\CashierQueueChanged;
use App\Events\KitchenBoardChanged;
use App\Events\WaiterAlert;
use App\Exceptions\CartChangedException;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderItem;
use App\Repositories\MenuRepository;
use App\Repositories\OrderRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Заказ гостя по QR-коду стола (ТЗ 2.3, 2.4): без регистрации и SMS.
 * Сервер сверяет цены и стоп-лист в момент заказа.
 */
class GuestOrderService
{
    public function __construct(
        private readonly MenuRepository $menu,
        private readonly OrderRepository $orders,
        private readonly StopListService $stopList,
        private readonly OrderCalculator $calculator,
        private readonly SettingsService $settings,
        private readonly Realtime $realtime,
        private readonly OrderHistory $history,
        private readonly StaffNotificationService $notifications,
    ) {}

    /** @param list<array{dish_id:int, quantity:int, price:int}> $lines */
    public function place(DiningTable $table, array $lines, ?string $comment, ?string $guestKey = null): Order
    {
        $dishes = $this->menu->activeDishesByIds(array_column($lines, 'dish_id'));
        $problems = [];

        foreach ($lines as $line) {
            $dish = $dishes->get($line['dish_id']);

            if ($dish === null || $this->stopList->isStopped($dish)) {
                $problems[] = ['dish_id' => (int) $line['dish_id'], 'type' => 'unavailable'];
            } elseif ($dish->currentPrice() !== (int) $line['price']) {
                $problems[] = ['dish_id' => $dish->id, 'type' => 'price_changed', 'old' => (int) $line['price'], 'new' => $dish->currentPrice()];
            }
        }

        if ($problems !== []) {
            throw new CartChangedException($problems);
        }

        $autoSend = ! (bool) $this->settings->get('qr_confirmation');

        [$order, $batch, $stations] = DB::transaction(function () use ($table, $lines, $dishes, $comment, $autoSend, $guestKey) {
            $order = $this->orders->activeForTableLocked($table);

            if ($order === null) {
                $order = Order::create([
                    'public_token' => Str::lower(Str::random(32)),
                    'dining_table_id' => $table->id,
                    'waiter_id' => null,
                    'source' => OrderSource::Qr->value,
                    'status' => OrderStatus::Open->value,
                    'opened_at' => now(),
                ]);
                $this->history->record($order, OrderEventType::Opened, ['table' => $table->number], byGuest: true);
            }

            $batch = $order->batch_counter + 1;
            $order->forceFill([
                'batch_counter' => $batch,
                'guest_comment' => trim(implode("\n", array_filter([$order->guest_comment, $comment]))) ?: null,
            ])->save();

            $stations = [];

            foreach ($lines as $line) {
                $dish = $dishes->get($line['dish_id']);
                $stations[] = $dish->station->value;

                $order->items()->create([
                    'dish_id' => $dish->id,
                    'name_tm' => $dish->name_tm,
                    'name_ru' => $dish->name_ru,
                    'price' => $dish->currentPrice(),
                    'quantity' => $line['quantity'],
                    'station' => $dish->station->value,
                    'status' => $autoSend ? OrderItemStatus::Sent->value : OrderItemStatus::Pending->value,
                    'comment' => $comment ? Str::limit($comment, 250) : null,
                    'batch' => $batch,
                    'sent_at' => $autoSend ? now() : null,
                    'guest_key' => $guestKey,
                ]);
            }

            $this->calculator->recalculate($order);
            $this->history->record($order, OrderEventType::ItemsOrdered, [
                'items' => OrderHistory::items($this->orders->itemsOfBatch($order, $batch, $autoSend ? OrderItemStatus::Sent : OrderItemStatus::Pending)),
                'comment' => $comment,
                'sent' => $autoSend,
            ], byGuest: true);

            return [$order, $batch, array_values(array_unique($stations))];
        });

        $this->realtime->send(new WaiterAlert('qr_order', $order->id, $table->number, $order->waiter_id, $batch));
        $this->realtime->hallOf($order->setRelation('table', $table));

        if ($autoSend) {
            $this->realtime->send(new KitchenBoardChanged($stations));
        }

        $this->notifications->notify(GuestEventType::QrOrdered, ['order_id' => $order->id, 'table' => $table->number]);

        return $order;
    }

    /**
     * Позиции, которые гость ещё может менять со своего телефона, по отправкам.
     *
     * @return list<array<string, mixed>>
     */
    public function editableBatches(Order $order, ?string $guestKey): array
    {
        if ($guestKey === null || ! $order->isHall() || ! $order->isActive()) {
            return [];
        }

        $items = $this->orders->pendingOfGuest($order, $guestKey);

        if ($items->isEmpty()) {
            return [];
        }

        $dishes = $this->dishesOf($items);

        return array_values($items->groupBy('batch')->map(fn (Collection $batch, int $number) => [
            'batch' => $number,
            'comment' => $batch->first()->comment,
            'items' => $batch->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'name_tm' => $i->name_tm,
                'name_ru' => $i->name_ru,
                'price' => $i->price,
                'quantity' => $i->quantity,
                'can_increase' => $this->increaseProblem($i, $dishes->get($i->dish_id)) === null,
            ])->values()->all(),
        ])->all());
    }

    /**
     * Гость меняет количество, убирает позиции или правит комментарий своей отправки,
     * пока официант её не принял. Всё убрано — отправка отменяется.
     * После кухни изменения только через сотрудника (ТЗ 2.4).
     *
     * @param  list<array{id:int, quantity:int}>  $lines  все позиции отправки, как их видит гость
     */
    public function updateBatch(Order $order, int $batch, array $lines, ?string $comment, string $guestKey): void
    {
        abort_unless($order->isHall(), 404);
        abort_unless($order->items()->where('batch', $batch)->where('guest_key', $guestKey)->exists(), 404);

        $quantities = collect($lines)->mapWithKeys(fn (array $l) => [(int) $l['id'] => (int) $l['quantity']]);

        $changed = DB::transaction(function () use ($order, $batch, $quantities, $comment, $guestKey) {
            $locked = $this->orders->lock($order);
            $items = $this->orders->pendingOfGuest($locked, $guestKey)->where('batch', $batch)->keyBy('id');

            // Официант успел принять заказ или экран гостя устарел — ничего не меняем.
            if (! $locked->isActive() || $items->keys()->sort()->values()->all() !== $quantities->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['order' => __('crm.guest.order_locked')])->status(409);
            }

            $oldComment = $items->first()->comment;
            $newComment = filled($comment) ? $comment : null;
            $quantityChanged = $items->contains(fn (OrderItem $i) => $i->quantity !== $quantities[$i->id]);

            if (! $quantityChanged && $oldComment === $newComment) {
                return false;
            }

            $dishes = $this->dishesOf($items);
            $changes = array_values($items->map(fn (OrderItem $i) => [
                'name_tm' => $i->name_tm, 'name_ru' => $i->name_ru, 'from' => $i->quantity, 'qty' => $quantities[$i->id],
            ])->all());
            $keepsItems = $quantities->contains(fn (int $q) => $q > 0);

            foreach ($items as $item) {
                $quantity = $quantities[$item->id];

                if ($quantity === 0) {
                    $item->update(['status' => OrderItemStatus::Removed->value, 'removed_reason' => OrderItem::REMOVED_BY_GUEST]);

                    continue;
                }

                if ($quantity > $item->quantity) {
                    $problem = $this->increaseProblem($item, $dishes->get($item->dish_id));

                    if ($problem !== null) {
                        throw ValidationException::withMessages([
                            'items' => __("crm.guest.{$problem}", ['dish' => $item->localizedName()]),
                        ]);
                    }
                }

                $item->update(['quantity' => $quantity, 'comment' => $newComment, 'guest_edited_at' => now()]);
            }

            $locked->guest_comment = $this->replaceComment($locked->guest_comment, $oldComment, $keepsItems ? $newComment : null);

            // Заказ, созданный по QR, без единой позиции закрываем; открытый официантом остаётся за столом.
            if ($locked->source === OrderSource::Qr
                && ! $locked->items()->where('status', '!=', OrderItemStatus::Removed->value)->exists()) {
                $locked->forceFill(['status' => OrderStatus::Cancelled->value, 'closed_at' => now()]);
            }

            $locked->save();
            $this->calculator->recalculate($locked);
            $this->history->record($locked, OrderEventType::GuestChanged, [
                'changes' => $changes,
                'comment' => $newComment,
                'cancelled' => $locked->status === OrderStatus::Cancelled,
            ], byGuest: true);

            return true;
        });

        if (! $changed) {
            return;
        }

        $order->refresh()->load('table');
        $this->realtime->send(new WaiterAlert('qr_changed', $order->id, $order->table?->number, $order->waiter_id, $batch));
        $this->realtime->send(new CashierQueueChanged($order->id));
        $this->realtime->hallOf($order);
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<int, Dish>
     */
    private function dishesOf(Collection $items): Collection
    {
        return $this->menu->activeDishesByIds(array_values($items->pluck('dish_id')->filter()->all()));
    }

    /** Добавить ещё порцию можно только по той же цене и если блюдо не в стопе. */
    private function increaseProblem(OrderItem $item, ?Dish $dish): ?string
    {
        if ($dish === null || $this->stopList->isStopped($dish)) {
            return 'dish_stopped';
        }

        return $dish->currentPrice() !== $item->price ? 'price_changed' : null;
    }

    /** Общий комментарий заказа складывается из комментариев отправок, по строке на каждую. */
    private function replaceComment(?string $all, ?string $old, ?string $new): ?string
    {
        if ($old === $new) {
            return $all;
        }

        $lines = "\n{$all}\n";
        $position = $old === null ? false : strrpos($lines, "\n{$old}\n");

        $lines = $position === false
            ? $lines.$new
            : substr_replace($lines, "\n{$new}\n", $position, strlen("\n{$old}\n"));

        return trim((string) preg_replace('/\n{2,}/', "\n", $lines)) ?: null;
    }
}
