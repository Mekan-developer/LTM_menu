<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderItemStatus;
use App\Enums\SystemRole;
use App\Events\WaiterAlert;
use App\Models\Delivery;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;

/** Официант отправил на кухню заказ из двух блюд. */
function twoDishesOnKitchen(): Collection
{
    $dishes = Dish::factory()->count(2)->create();

    test()->actingAs(staff(SystemRole::Waiter))->post(route('waiter.open', DiningTable::factory()->create()));
    $order = Order::sole();
    test()->post(route('waiter.items.store', $order), [
        'items' => $dishes->map(fn (Dish $d) => ['dish_id' => $d->id, 'quantity' => 1])->all(),
    ]);
    test()->post(route('waiter.send', $order));
    test()->actingAs(staff(SystemRole::Cook));

    return $order->items()->orderBy('id')->get();
}

it('«Готово» по одному блюду не трогает остальные, и официант получает сигнал', function () {
    [$first, $second] = twoDishesOnKitchen();
    Event::fake([WaiterAlert::class]);

    $this->post(route('kitchen.ready', $first))->assertSessionHasNoErrors();

    expect($first->fresh())->status->toBe(OrderItemStatus::Ready)->ready_at->not->toBeNull()
        ->and($second->fresh()->status)->toBe(OrderItemStatus::Sent);
    Event::assertDispatched(WaiterAlert::class, fn (WaiterAlert $e) => $e->type === 'ready' && $e->orderId === $first->order_id);
});

it('готовое блюдо остаётся на карточке отмеченным, пока не готово всё', function () {
    [$first, $second] = twoDishesOnKitchen();

    $this->post(route('kitchen.ready', $first));

    $this->get(route('kitchen.index', 'kitchen'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('board.tickets', 1)
        ->where('board.tickets.0.items.0.done', true)
        ->where('board.tickets.0.items.1.done', false));

    $this->post(route('kitchen.ready', $second));

    $this->get(route('kitchen.index', 'kitchen'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('board.tickets', 0));
});

it('повторное «Готово» отклоняется и не сдвигает время готовности', function () {
    [$first] = twoDishesOnKitchen();
    $this->post(route('kitchen.ready', $first));
    $readyAt = $first->fresh()->ready_at;
    $this->travel(5)->minutes();

    $this->post(route('kitchen.ready', $first))->assertSessionHasErrors('item');

    expect($first->fresh()->ready_at)->toEqual($readyAt);
});

it('без права на экран кухни отметить блюдо готовым нельзя', function () {
    [$first] = twoDishesOnKitchen();

    $this->actingAs(staff(SystemRole::Waiter))->post(route('kitchen.ready', $first))->assertForbidden();

    expect($first->fresh()->status)->toBe(OrderItemStatus::Sent);
});

it('доставка становится готовой только после последнего блюда', function () {
    $dishes = Dish::factory()->count(2)->create();
    $this->actingAs(staff(SystemRole::HallAdmin))->post(route('deliveries.store'), [
        'type' => 'delivery', 'name' => 'Merdan', 'phone' => '61234567', 'address' => 'Aşgabat', 'method' => 'cash',
        'items' => $dishes->map(fn (Dish $d) => ['dish_id' => $d->id, 'quantity' => 1])->all(),
    ]);
    $delivery = Delivery::sole();
    $this->post(route('deliveries.action', $delivery), ['action' => 'kitchen'])->assertSessionHasNoErrors();
    [$first, $second] = $delivery->order->items()->orderBy('id')->get();
    $this->actingAs(staff(SystemRole::Cook));

    $this->post(route('kitchen.ready', $first));

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Cooking);

    $this->post(route('kitchen.ready', $second));

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Ready);
});

it('заказ, удалённый в корзину, уходит с экрана кухни, а после восстановления возвращается', function () {
    [$first] = twoDishesOnKitchen();
    $order = Order::sole();
    $this->actingAs(staff(SystemRole::Owner))
        ->delete(route('orders.destroy', $order), ['reason' => 'ошибочный заказ'])->assertSessionHasNoErrors();
    $this->actingAs(staff(SystemRole::Cook));

    $this->get(route('kitchen.index', 'kitchen'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('board.tickets', 0));
    $this->post(route('kitchen.ready', $first))->assertNotFound();
    expect($first->fresh()->status)->toBe(OrderItemStatus::Sent);

    $this->actingAs(staff(SystemRole::Owner))->post(route('orders.restore', $order));
    $this->actingAs(staff(SystemRole::Cook));

    $this->get(route('kitchen.index', 'kitchen'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('board.tickets', 1));
});

it('оплаченный стол уходит из «Ждут выдачи»', function () {
    [$first] = twoDishesOnKitchen();
    $this->post(route('kitchen.ready', $first));

    $this->get(route('kitchen.index', 'kitchen'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('board.pickup', 1));

    $this->actingAs(staff(SystemRole::Cashier))
        ->post(route('cashier.pay', Order::sole()), ['method' => 'cash'])->assertSessionHasNoErrors();
    $this->actingAs(staff(SystemRole::Cook));

    $this->get(route('kitchen.index', 'kitchen'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('board.pickup', 0));
});
