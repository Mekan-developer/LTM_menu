<?php

namespace App\Services;

use App\Enums\GuestEventType;
use App\Enums\OrderEventType;
use App\Enums\WaiterCallType;
use App\Events\WaiterAlert;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Models\WaiterCall;
use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Гость зовёт официанта со страницы заказа: счёт или другая просьба. */
class WaiterCallService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly WaiterOrderService $waiterOrders,
        private readonly Realtime $realtime,
        private readonly OrderHistory $history,
        private readonly StaffNotificationService $notifications,
    ) {}

    /**
     * Повторный вызов того же типа не плодит записи: обновляется комментарий,
     * официант получает сигнал ещё раз, а время ожидания считается с первого вызова.
     */
    public function call(Order $order, WaiterCallType $type, ?string $comment): void
    {
        abort_unless($order->isHall(), 404);

        $isNew = DB::transaction(function () use ($order, $type, $comment) {
            $locked = $this->orders->lock($order);

            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['order' => __('crm.order.closed')])->status(409);
            }

            $call = $locked->openCalls()->where('type', $type->value)->first()
                ?? new WaiterCall(['branch_id' => Branch::currentId(), 'order_id' => $locked->id, 'type' => $type]);

            $call->fill(['comment' => $comment])->save();
            $this->history->record($locked, OrderEventType::WaiterCalled, ['call' => $type->value, 'comment' => $comment], byGuest: true);

            return $call->wasRecentlyCreated;
        });

        $this->alert('call', $order);

        // Повторное нажатие не плодит записи в колокольчике.
        if ($isNew) {
            $this->notifications->notify(GuestEventType::WaiterCalled, [
                'order_id' => $order->id, 'table' => $order->table?->number, 'call' => $type->value, 'comment' => $comment,
            ]);
        }
    }

    /** Официант выполнил просьбу гостя. */
    public function resolve(WaiterCall $call, User $waiter): void
    {
        $order = $call->loadMissing('order')->order;
        $this->waiterOrders->authorizeHandle($order, $waiter);

        if ($call->resolved_at !== null) {
            return;
        }

        $call->update(['resolved_at' => now(), 'resolved_by' => $waiter->id]);
        $this->history->record($order, OrderEventType::CallDone, ['call' => $call->type->value], $waiter);

        // Остальные экраны официантов убирают карточку.
        $this->alert('call_done', $order);
    }

    private function alert(string $type, Order $order): void
    {
        $order->loadMissing('table');
        $this->realtime->send(new WaiterAlert($type, $order->id, $order->table?->number, $order->waiter_id));
    }
}
