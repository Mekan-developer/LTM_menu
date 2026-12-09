<?php

namespace App\Http\Controllers\Orders;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\OrderListRequest;
use App\Http\Requests\Orders\OrderReasonRequest;
use App\Models\ActionLog;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Tip;
use App\Repositories\OrderMonitorRepository;
use App\Services\OrderLifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «Все заказы»: мониторинг зала, QR, доставки и самовывоза за период (по умолчанию — сегодня). */
class OrderController extends Controller
{
    private const MAX_DAYS = 92;

    public function __construct(
        private readonly OrderMonitorRepository $orders,
        private readonly OrderLifecycleService $lifecycle,
    ) {}

    public function index(OrderListRequest $request): Response
    {
        [$from, $to] = $this->period($request->validated('from'), $request->validated('to'));
        $filters = $request->filters();
        // Телефоны гостей — только с правом «Гости», как в отчётах.
        $canGuests = $request->user()->hasPermission(Permission::Guests);
        $show = $request->filled('show') ? (int) $request->validated('show') : null;
        $user = $request->user();
        $canDelete = $user->hasPermission(Permission::DeleteOrders);
        // Корзина — только тем, кто может удалять; остальным параметр ничего не даёт.
        $trash = $canDelete && $request->boolean('trash');

        return Inertia::render('Orders/Index', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'filters' => $filters,
            'trash' => $trash,
            'trashCount' => fn () => $canDelete ? $this->orders->trashCount() : 0,
            'abilities' => [
                'delete' => $canDelete,
                'reopen' => $user->hasPermission(Permission::CancelPayment),
                'purge' => $user->isOwner(),
            ],
            'trashDays' => (int) config('restaurant.trash_days'),
            'summary' => fn () => $this->orders->summary($from, $to, $filters),
            // «Сейчас в работе» считает только заказы периода — о более старых незакрытых предупреждаем отдельно.
            'olderActive' => fn () => $trash ? ['count' => 0, 'since' => null] : $this->orders->activeBefore($from),
            'orders' => function () use ($from, $to, $filters, $canGuests, $trash) {
                $page = $trash ? $this->orders->trash($filters) : $this->orders->list($from, $to, $filters);

                return [
                    'data' => collect($page->items())->map(fn (Order $o) => $this->row($o, $canGuests))->values(),
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'total' => $page->total(),
                ];
            },
            'waiters' => fn () => $this->orders->waiters($from, $to),
            // Карточка заказа в боковой панели: ?show=ID
            'detail' => fn () => $show !== null ? $this->detail($show, $canGuests, $canDelete) : null,
        ]);
    }

    /** Удалить в корзину: оплата отменяется, бонусы и склад возвращаются. */
    public function destroy(OrderReasonRequest $request, Order $order): RedirectResponse
    {
        $this->lifecycle->delete($order, $request->string('reason')->value(), $request->user());

        return back()->with('success', __('crm.orders.deleted'));
    }

    /** Завершённый заказ — снова в работу. */
    public function reopen(OrderReasonRequest $request, Order $order): RedirectResponse
    {
        $this->lifecycle->reopen($order, $request->string('reason')->value(), $request->user());

        return back()->with('success', __('crm.orders.reopened'));
    }

    public function restore(Request $request, Order $order): RedirectResponse
    {
        $this->lifecycle->restore($order, $request->user());

        return back()->with('success', __('crm.orders.restored'));
    }

    /** Окончательно удалить из корзины — только владелец. */
    public function purge(Request $request, Order $order): RedirectResponse
    {
        $this->lifecycle->purge($order, $request->user());

        return back()->with('success', __('crm.orders.purged'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(?string $from, ?string $to): array
    {
        $end = $to ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now()->endOfDay();
        $start = $from ? CarbonImmutable::parse($from)->startOfDay() : $end->startOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1)->startOfDay();
        }

        return [$start, $end];
    }

    /** @return array<string, mixed> */
    private function row(Order $o, bool $canGuests): array
    {
        return [
            'id' => $o->id,
            'opened_at' => $o->opened_at->toIso8601String(),
            'paid_at' => $o->paid_at?->toIso8601String(),
            'channel' => $o->channel->value,
            'source' => $o->source->value,
            'status' => $o->status->value,
            'delivery_status' => $o->delivery?->status->value,
            'table' => $o->table?->number,
            'waiter' => $o->waiter?->name,
            'guest' => $o->delivery->customer_name ?? $o->guest?->name,
            'phone' => $canGuests ? ($o->delivery->phone ?? $o->guest?->phone) : null,
            'items_qty' => (int) ($o->getAttribute('items_qty') ?? 0),
            'total' => $o->total,
            'method' => $o->activePayment?->method->value,
            'deleted' => $o->trashed() ? [
                'at' => $o->deleted_at?->toIso8601String(),
                'by' => $o->deletedBy?->name,
                'reason' => $o->delete_reason,
                'purge_at' => $o->deleted_at?->copy()->addDays((int) config('restaurant.trash_days'))->toIso8601String(),
            ] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function detail(int $id, bool $canGuests, bool $withTrashed): ?array
    {
        $o = $this->orders->detail($id, $withTrashed);

        if ($o === null) {
            return null;
        }

        return $this->row($o, $canGuests) + [
            'hall' => $o->table?->hall ? ['id' => $o->table->hall->id, 'name_tm' => $o->table->hall->name_tm, 'name_ru' => $o->table->hall->name_ru] : null,
            'table_id' => $o->dining_table_id,
            'table_deleted' => (bool) $o->table?->trashed(),
            'guest_comment' => $o->guest_comment,
            'subtotal' => $o->subtotal,
            'discount_percent' => $o->discount_percent,
            'discount_amount' => $o->discount_amount,
            'delivery_fee' => $o->delivery_fee,
            'bill_requested_at' => $o->bill_requested_at?->toIso8601String(),
            'closed_at' => $o->closed_at?->toIso8601String(),
            'items' => $o->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'name_tm' => $i->name_tm,
                'name_ru' => $i->name_ru,
                'price' => $i->price,
                'qty' => $i->quantity,
                'total' => $i->lineTotal(),
                'status' => $i->status->value,
                'comment' => $i->comment,
                'added_by' => $i->addedBy?->name,
                'sent_at' => $i->sent_at?->toIso8601String(),
                'ready_at' => $i->ready_at?->toIso8601String(),
                'served_at' => $i->served_at?->toIso8601String(),
                'removed_reason' => $i->removed_reason,
                'removed_by' => $i->removedBy?->name,
            ])->values(),
            'payments' => $o->payments->map(fn (Payment $p) => [
                'id' => $p->id,
                'method' => $p->method->value,
                'cash' => $p->cash_amount,
                'card' => $p->card_amount,
                'total' => $p->total,
                'cashier' => $p->cashier?->name,
                'created_at' => $p->created_at?->toIso8601String(),
                'cancelled_at' => $p->cancelled_at?->toIso8601String(),
                'cancel_reason' => $p->cancel_reason,
                'tips' => (int) $p->tips->sum(fn (Tip $t) => $t->amount),
            ])->values(),
            'delivery' => $o->delivery ? [
                'status' => $o->delivery->status->value,
                'address' => $o->delivery->address,
                ...$o->delivery->addressDetails(),
                'change_from' => $o->delivery->change_from,
                'planned_method' => $o->delivery->planned_method->value,
                'courier' => $o->delivery->courier?->name,
                'accepted_at' => $o->delivery->accepted_at?->toIso8601String(),
                'cooking_at' => $o->delivery->cooking_at?->toIso8601String(),
                'ready_at' => $o->delivery->ready_at?->toIso8601String(),
                'picked_at' => $o->delivery->picked_at?->toIso8601String(),
                'finished_at' => $o->delivery->finished_at?->toIso8601String(),
                'cancelled_at' => $o->delivery->cancelled_at?->toIso8601String(),
                'cancel_reason' => $o->delivery->cancel_reason,
            ] : null,
            'events' => $o->events->map(fn (OrderEvent $e) => [
                'id' => $e->id,
                'type' => $e->type->value,
                'user' => $e->user?->name,
                'by_guest' => $e->by_guest,
                'payload' => $e->payload,
                'created_at' => $e->created_at->toIso8601String(),
            ])->values(),
            'logs' => $this->orders->logs($o)->map(fn (ActionLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'user' => $l->user?->name,
                'payload' => $l->payload,
                'created_at' => $l->created_at->toIso8601String(),
            ])->values(),
        ];
    }
}
