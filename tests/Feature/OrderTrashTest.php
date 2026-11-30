<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderEventType;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\BonusTransaction;
use App\Models\Delivery;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Tip;
use App\Repositories\ReportRepository;
use App\Services\CashierService;
use App\Services\SettingsService;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->owner = staff(SystemRole::Owner);
});

/** Заказ зала отправлен на кухню; цена блюда 100 TMT, на порцию уходит 0,5 кг продукта из 10 кг на складе. */
function trashSentOrder(?DiningTable $table = null): Order
{
    $product = Product::factory()->create();
    StockBalance::create(['branch_id' => 1, 'product_id' => $product->id, 'quantity' => 10, 'min_quantity' => 0]);
    $dish = Dish::factory()->create(['price' => 10000]);
    $dish->ingredients()->create(['product_id' => $product->id, 'quantity' => 0.5]);

    test()->actingAs(test()->owner)->post(route('waiter.open', $table ?? DiningTable::factory()->create()));
    $order = Order::query()->latest('id')->firstOrFail();
    test()->post(route('waiter.items.store', $order), ['items' => [['dish_id' => $dish->id, 'quantity' => 2]]]);
    test()->post(route('waiter.send', $order));

    return $order->fresh();
}

/** Тот же заказ, оплаченный гостем с телефоном: бонусы 5 % и чаевые. */
function trashPaidOrder(): Order
{
    app(SettingsService::class)->update(['bonus_enabled' => true, 'bonus_accrual_percent' => 5]);
    $order = trashSentOrder();
    test()->post(route('cashier.pay', $order), ['method' => 'cash', 'guest_phone' => '61234567', 'tip_amount' => '3', 'tip_method' => 'cash'])
        ->assertSessionHasNoErrors();

    return $order->fresh();
}

function deleteOrder(Order $order, string $reason = 'ошибка официанта'): TestResponse
{
    return test()->delete(route('orders.destroy', $order), ['reason' => $reason]);
}

function stockLeft(): float
{
    return (float) StockBalance::sole()->quantity;
}

it('удаление оплаченного заказа откатывает деньги, чаевые, бонусы и склад', function () {
    $order = trashPaidOrder();
    expect(stockLeft())->toBe(9.0)->and($order->guest->bonus_balance)->toBe(1000);

    deleteOrder($order)->assertSessionHasNoErrors();

    $trashed = Order::onlyTrashed()->sole();
    $day = app(CashierService::class)->daySummary();
    expect($trashed)->status->toBe(OrderStatus::Refunded)->deleted_by->toBe($this->owner->id)->delete_reason->toBe('ошибка официанта')
        ->and($day)->toMatchArray(['count' => 0, 'total' => 0, 'cash' => 0, 'tips_cash' => 0])
        ->and($order->guest->fresh()->bonus_balance)->toBe(0)
        ->and(stockLeft())->toBe(10.0)
        ->and(Order::count())->toBe(0)
        ->and(ActionLog::where('action', 'order_deleted')->count())->toBe(1);
});

it('удалённый заказ пропадает с кухни, из кассы и по прямым ссылкам', function () {
    $order = trashSentOrder();
    $item = $order->items()->sole();

    deleteOrder($order);

    $this->get(route('kitchen.index', 'kitchen'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('board.tickets', 0));
    $this->post(route('kitchen.ready', $item->id))->assertNotFound();
    $this->get(route('waiter.order', $order->id))->assertNotFound();
    $this->getJson(route('guest.order.status', $order->public_token))->assertNotFound();
    $this->get(route('orders.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('orders.total', 0)->where('summary.count', 0)->where('trashCount', 1));
    expect(app(ReportRepository::class)->activeOrdersCount())->toBe(0);
});

it('корзина показывает кто, когда и почему удалил, вместе с составом и историей', function () {
    $order = trashSentOrder();
    deleteOrder($order, 'дубль');

    $this->get(route('orders.index', ['trash' => 1, 'show' => $order->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('orders.data.0.deleted.by', $this->owner->name)
            ->where('orders.data.0.deleted.reason', 'дубль')
            ->where('orders.data.0.items_qty', 2)
            ->has('detail.items', 1)
            ->where('detail.events.0.type', 'opened')
            ->where('detail.events.1.type', 'items_sent')
            ->where('detail.events.2.type', 'deleted')
            ->where('detail.events.2.user', $this->owner->name));
});

it('ищет в корзине доставку по имени и телефону гостя', function (string $term) {
    $dish = Dish::factory()->create();
    $this->actingAs($this->owner)->post(route('deliveries.store'), [
        'type' => 'pickup', 'name' => 'Merdan', 'phone' => '61234567', 'method' => 'cash',
        'items' => [['dish_id' => $dish->id, 'quantity' => 1]],
    ]);
    deleteOrder(Order::sole());

    $this->get(route('orders.index', ['trash' => 1, 'q' => $term]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('orders.total', 1)->where('orders.data.0.guest', 'Merdan'));
})->with(['имя' => 'merd', 'телефон' => '61234567']);

it('без права на удаление корзина не видна и действия запрещены', function () {
    $order = trashSentOrder();
    $trashed = trashSentOrder();
    deleteOrder($trashed);
    $this->actingAs(staff(SystemRole::HallAdmin));

    $this->get(route('orders.index', ['trash' => 1, 'show' => $trashed->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('trash', false)->where('trashCount', 0)->where('detail', null));
    deleteOrder($order)->assertForbidden();
    $this->post(route('orders.restore', $trashed->id))->assertForbidden();
    $this->post(route('orders.reopen', $order), ['reason' => 'проверка'])->assertForbidden();
    expect(Order::count())->toBe(1);
});

it('не удаляет заказ без причины', function () {
    deleteOrder(trashSentOrder(), '')->assertSessionHasErrors('reason');

    expect(Order::count())->toBe(1);
});

it('восстанавливает заказ в работу за свой стол', function () {
    $order = trashSentOrder();
    deleteOrder($order);

    $this->post(route('orders.restore', $order->id))->assertSessionHasNoErrors();

    expect(Order::sole())->status->toBe(OrderStatus::Open)->deleted_by->toBeNull()->delete_reason->toBeNull()
        ->and(OrderItem::sole()->status)->toBe(OrderItemStatus::Sent);
});

it('не восстанавливает заказ, если стол уже занят другим', function () {
    $table = DiningTable::factory()->create();
    $order = trashSentOrder($table);
    deleteOrder($order);
    $this->post(route('waiter.open', $table));

    $this->post(route('orders.restore', $order->id))->assertSessionHasErrors('order');

    expect(Order::onlyTrashed()->count())->toBe(1);
});

it('возвращает оплаченный заказ в работу, и повторная оплата снова сходится по деньгам и складу', function () {
    $order = trashPaidOrder();

    $this->post(route('orders.reopen', $order), ['reason' => 'забыли напиток'])->assertSessionHasNoErrors();

    expect($order->fresh())->status->toBe(OrderStatus::Open)->paid_at->toBeNull()->total->toBe(20000)
        ->and(stockLeft())->toBe(10.0)
        ->and($order->guest->fresh()->bonus_balance)->toBe(0)
        ->and(Payment::sole()->cancel_reason)->toBe('забыли напиток');

    $this->post(route('cashier.pay', $order), ['method' => 'card'])->assertSessionHasNoErrors();

    expect(stockLeft())->toBe(9.0)
        ->and($order->guest->fresh()->bonus_balance)->toBe(1000)
        ->and(app(CashierService::class)->daySummary())->toMatchArray(['count' => 1, 'total' => 20000]);

    deleteOrder($order->fresh());

    expect(stockLeft())->toBe(10.0)->and($order->guest->fresh()->bonus_balance)->toBe(0);
});

it('вернуть в работу можно только завершённый заказ', function () {
    $order = trashSentOrder();

    $this->post(route('orders.reopen', $order), ['reason' => 'проверка'])->assertSessionHasErrors('order');
});

it('доставка после возврата в работу снова ждёт вручения', function () {
    $dish = Dish::factory()->create();
    $courier = staff(SystemRole::Courier);
    $this->actingAs($this->owner)->post(route('deliveries.store'), [
        'type' => 'delivery', 'name' => 'Merdan', 'phone' => '61234567', 'address' => 'Köşi 5', 'method' => 'cash',
        'items' => [['dish_id' => $dish->id, 'quantity' => 1]],
    ]);
    $delivery = Delivery::sole();
    $this->post(route('deliveries.action', $delivery), ['action' => 'courier', 'courier_id' => $courier->id]);
    $this->post(route('deliveries.action', $delivery), ['action' => 'kitchen']);
    $this->post(route('kitchen.ready', OrderItem::sole()));
    $this->post(route('deliveries.action', $delivery), ['action' => 'pick_up']);
    $this->post(route('deliveries.complete', $delivery), ['method' => 'cash'])->assertSessionHasNoErrors();

    $this->post(route('orders.reopen', $delivery->order_id), ['reason' => 'не вручён'])->assertSessionHasNoErrors();

    expect($delivery->fresh())->status->toBe(DeliveryStatus::Ready)->finished_at->toBeNull()
        ->and(app(CashierService::class)->daySummary())->toMatchArray(['courier_cash' => 0, 'total' => 0]);
});

it('владелец удаляет из корзины навсегда: не остаётся ничего, кроме записи в журнале', function () {
    $order = trashPaidOrder();
    deleteOrder($order);

    $this->delete(route('orders.purge', $order->id))->assertSessionHasNoErrors();

    expect(Order::withTrashed()->count())->toBe(0)
        ->and(OrderItem::withoutGlobalScopes()->count())->toBe(0)
        ->and(Payment::withoutGlobalScopes()->count())->toBe(0)
        ->and(Tip::count() + BonusTransaction::count() + OrderEvent::count())->toBe(0)
        ->and(StockMovement::where('order_id', $order->id)->count())->toBe(0)
        ->and(stockLeft())->toBe(10.0)
        ->and(ActionLog::where('action', 'order_purged')->sole()->payload)->toMatchArray(['order_id' => $order->id, 'auto' => false]);
});

it('окончательное удаление доступно только владельцу', function () {
    $order = trashSentOrder();
    deleteOrder($order);
    $admin = staff(SystemRole::HallAdmin);
    $admin->role->permissions()->create(['permission' => 'delete_orders']);

    $this->actingAs($admin->fresh())->delete(route('orders.purge', $order->id))->assertForbidden();

    expect(Order::onlyTrashed()->count())->toBe(1);
});

it('нельзя удалить навсегда заказ, который не в корзине', function () {
    $order = trashSentOrder();

    $this->delete(route('orders.purge', $order->id))->assertNotFound();

    expect(Order::count())->toBe(1);
});

it('по истечении срока корзина очищается сама, свежие заказы остаются', function () {
    $old = trashSentOrder();
    deleteOrder($old);
    $this->travel(29)->days();
    $fresh = trashSentOrder();
    deleteOrder($fresh);
    $this->travel(1)->days();

    $this->artisan('crm:orders-purge')->assertSuccessful();

    expect(Order::onlyTrashed()->pluck('id')->all())->toBe([$fresh->id]);
});

it('стол с заказом в корзине удаляется без ошибки', function () {
    $table = DiningTable::factory()->create();
    deleteOrder(trashSentOrder($table));

    $this->delete(route('tables.destroy', $table))->assertSessionHasNoErrors();

    expect($table->fresh()->trashed())->toBeTrue();
});

it('история сохраняет, кто что сделал, включая действия гостя', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();
    $this->postJson(route('guest.orders.store', $table->qr_token), [
        'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => $dish->price]],
    ])->assertCreated();
    $order = Order::sole();
    $waiter = staff(SystemRole::Waiter);

    $this->actingAs($waiter)->post(route('waiter.qr.confirm', [$order, 1]));
    $this->actingAs(staff(SystemRole::Cook))->post(route('kitchen.ready', OrderItem::sole()));
    $this->actingAs($waiter)->post(route('waiter.bill', $order));

    $events = $order->events()->get();
    expect($events->pluck('type')->all())->toBe([
        OrderEventType::Opened, OrderEventType::ItemsOrdered, OrderEventType::QrConfirmed,
        OrderEventType::ItemReady, OrderEventType::BillRequested,
    ])
        ->and($events[0])->by_guest->toBeTrue()->user_id->toBeNull()
        ->and($events[2]->user_id)->toBe($waiter->id);
});
