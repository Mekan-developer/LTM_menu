<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderEventType;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Events\CashierQueueChanged;
use App\Events\DeliveriesChanged;
use App\Events\KitchenBoardChanged;
use App\Events\WaiterAlert;
use App\Models\BonusTransaction;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Models\Tip;
use App\Models\User;
use App\Repositories\OrderRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Удаление заказа в корзину, восстановление, окончательное удаление и возврат завершённого заказа в работу.
 * Деньги, чаевые, бонусы и склад всегда откатываются отменой оплаты — тем же путём, что и на кассе.
 */
class OrderLifecycleService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CashierService $cashier,
        private readonly OrderCalculator $calculator,
        private readonly OrderHistory $history,
        private readonly ActionLogger $logger,
        private readonly Realtime $realtime,
    ) {}

    /** В корзину: оплата отменяется, заказ пропадает из всех экранов и отчётов. */
    public function delete(Order $order, string $reason, User $user): void
    {
        $this->assertAllowed($user, Permission::DeleteOrders);

        $order = DB::transaction(function () use ($order, $reason, $user) {
            $order = $this->orders->lock($order);
            $statusBefore = $order->status;
            $this->reversePayments($order, $reason, $user);
            $order->refresh();
            $order->forceFill(['deleted_by' => $user->id, 'delete_reason' => $reason])->save();

            $payload = ['reason' => $reason, 'status' => $statusBefore->value, 'total' => $order->total];
            $this->history->record($order, OrderEventType::Deleted, $payload, $user);
            $this->logger->log(ActionLogger::ORDER_DELETED, $order, ['order_id' => $order->id, ...$payload], $user);
            $order->delete();

            return $order;
        });

        $this->refreshScreens($order, 'order_deleted');
    }

    /**
     * Из корзины обратно. Отменённая при удалении оплата не возвращается сама:
     * оплаченный заказ восстаётся «возвратом», его можно вернуть в работу и оплатить заново.
     */
    public function restore(Order $order, User $user): void
    {
        $this->assertAllowed($user, Permission::DeleteOrders);

        $order = DB::transaction(function () use ($order, $user) {
            $order = Order::onlyTrashed()->lockForUpdate()->findOrFail($order->id);

            if ($order->isActive() && $order->isHall()) {
                $this->assertTableFree($order);
            }

            $order->forceFill(['deleted_by' => null, 'delete_reason' => null]);
            $order->restore();

            $this->history->record($order, OrderEventType::Restored, [], $user);
            $this->logger->log(ActionLogger::ORDER_RESTORED, $order, ['order_id' => $order->id, 'total' => $order->total], $user);

            return $order;
        });

        $this->refreshScreens($order, 'order_changed');
    }

    /** Оплаченный или возвращённый заказ снова в работе: оплата отменяется, счёт открыт. */
    public function reopen(Order $order, string $reason, User $user): void
    {
        // Возврат в работу отменяет оплату — нужно то же право, что и на кассе.
        $this->assertAllowed($user, Permission::CancelPayment);

        $order = DB::transaction(function () use ($order, $reason, $user) {
            $order = $this->orders->lock($order);

            if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true)) {
                throw ValidationException::withMessages(['order' => __('crm.orders.not_completed')]);
            }

            if ($order->isHall()) {
                $this->assertTableFree($order);
            }

            $statusBefore = $order->status;
            $this->reversePayments($order, $reason, $user);
            $order->refresh();
            $order->forceFill([
                'status' => OrderStatus::Open->value,
                'paid_at' => null,
                'closed_at' => null,
                'bill_requested_at' => null,
                'bonus_paid' => 0,
                'discount_percent' => 0,
            ])->save();
            $this->calculator->recalculate($order);
            $this->reopenDelivery($order);

            $payload = ['reason' => $reason, 'status' => $statusBefore->value, 'total' => $order->total];
            $this->history->record($order, OrderEventType::Reopened, $payload, $user);
            $this->logger->log(ActionLogger::ORDER_REOPENED, $order, ['order_id' => $order->id, ...$payload], $user);

            return $order;
        });

        $this->refreshScreens($order, 'order_changed');
    }

    /**
     * Окончательное удаление из корзины: заказ и всё, что с ним связано, исчезает из системы.
     * В журнале действий остаётся только запись о том, что и кем было удалено.
     * Вручную — только владелец; без пользователя — по истечении срока хранения.
     */
    public function purge(Order $order, ?User $user = null): void
    {
        if ($user !== null && ! $user->isOwner()) {
            throw new AuthorizationException(__('crm.errors.forbidden'));
        }

        DB::transaction(function () use ($order, $user) {
            $order = Order::onlyTrashed()->lockForUpdate()->findOrFail($order->id);
            $summary = [
                'order_id' => $order->id,
                'total' => $order->total,
                'reason' => $order->delete_reason,
                'deleted_at' => $order->deleted_at?->toIso8601String(),
                'deleted_by' => $order->deletedBy()->value('name'),
                'auto' => $user === null,
            ];

            // Движения бонусов и склада по заказу уже уравновешены отменой оплаты — остатки не меняются.
            BonusTransaction::query()->where('order_id', $order->id)->delete();
            StockMovement::query()->where('order_id', $order->id)->delete();
            Tip::query()->where('order_id', $order->id)->delete();
            Payment::query()->withoutGlobalScope(Payment::TRASHED_ORDER_SCOPE)->where('order_id', $order->id)->delete();
            // Позиции, доставка, отзыв, вызовы и история удаляются вместе с заказом (cascade).
            $order->forceDelete();

            $this->logger->log(ActionLogger::ORDER_PURGED, null, $summary, $user);
        });
    }

    /** Заказы, пролежавшие в корзине дольше срока хранения. */
    public function purgeExpired(): int
    {
        $expired = Order::onlyTrashed()
            ->where('deleted_at', '<=', now()->subDays((int) config('restaurant.trash_days')))
            ->get();

        $expired->each(fn (Order $order) => $this->purge($order));

        return $expired->count();
    }

    private function reversePayments(Order $order, string $reason, User $user): void
    {
        foreach ($order->payments()->whereNull('cancelled_at')->lockForUpdate()->get() as $payment) {
            $this->cashier->reverse($payment, $reason, $user);
        }
    }

    /** Зальный заказ может вернуться только за свой стол и только если тот свободен. */
    private function assertTableFree(Order $order): void
    {
        $table = DiningTable::query()->lockForUpdate()->find($order->dining_table_id);

        if ($table === null || ! $table->is_active) {
            throw ValidationException::withMessages(['order' => __('crm.orders.table_gone')]);
        }

        $other = $this->orders->activeForTableLocked($table);

        if ($other !== null && $other->id !== $order->id) {
            throw ValidationException::withMessages(['order' => __('crm.orders.table_busy', ['table' => $table->number])]);
        }
    }

    /** Доставка и самовывоз снова ждут: на кухне — «готовится», иначе — «готов». Наличные курьера считаются заново. */
    private function reopenDelivery(Order $order): void
    {
        $delivery = $order->delivery()->first();

        if ($delivery === null) {
            return;
        }

        $cooking = $order->items()->where('status', OrderItemStatus::Sent->value)->exists();

        $delivery->forceFill([
            'status' => ($cooking ? DeliveryStatus::Cooking : DeliveryStatus::Ready)->value,
            'picked_at' => null,
            'finished_at' => null,
            'cash_received_at' => null,
            'cash_received_by' => null,
        ])->save();
    }

    private function refreshScreens(Order $order, string $alert): void
    {
        $order->load('table');
        $this->realtime->send(new KitchenBoardChanged(['kitchen', 'bar']));
        $this->realtime->send(new CashierQueueChanged($order->id));
        $this->realtime->hallOf($order);

        if ($order->isHall()) {
            $this->realtime->send(new WaiterAlert($alert, $order->id, $order->table?->number, $order->waiter_id));
        } else {
            $this->realtime->send(new DeliveriesChanged($order->id, $order->status->value));
        }
    }

    private function assertAllowed(User $user, Permission $permission): void
    {
        if (! $user->hasPermission($permission)) {
            throw new AuthorizationException(__('crm.errors.forbidden'));
        }
    }
}
