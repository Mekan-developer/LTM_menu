<?php

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\StopMode;
use App\Enums\SystemRole;
use App\Enums\WaiterCallType;
use App\Events\WaiterAlert;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Order;
use App\Models\StopListEntry;
use App\Models\WaiterCall;
use App\Repositories\ReportRepository;
use App\Services\TableService;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

it('принимает QR-заказ и ждёт подтверждения официанта', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create(['price' => 8500]);

    $this->postJson(route('guest.orders.store', $table->qr_token), [
        'items' => [['dish_id' => $dish->id, 'quantity' => 2, 'price' => 8500]],
        'comment' => 'без лука',
    ])->assertCreated()->assertJsonStructure(['status_url']);

    $order = Order::with('items')->sole();

    expect($order->waiter_id)->toBeNull()
        ->and($order->items)->toHaveCount(1)
        ->and($order->items->first()->status)->toBe(OrderItemStatus::Pending)
        ->and($order->total)->toBe(0); // в счёт идут только подтверждённые позиции
});

it('сообщает гостю об изменившейся цене до отправки', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create(['price' => 9000]);

    $this->postJson(route('guest.orders.store', $table->qr_token), [
        'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => 8500]],
    ])->assertStatus(409)
        ->assertJsonPath('problems.0.type', 'price_changed')
        ->assertJsonPath('problems.0.new', 9000);

    expect(Order::count())->toBe(0);
});

it('не принимает блюдо из стоп-листа', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();

    StopListEntry::create(['stoppable_type' => 'dish', 'stoppable_id' => $dish->id, 'mode' => StopMode::Manual->value]);

    $this->postJson(route('guest.orders.store', $table->qr_token), [
        'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => $dish->price]],
    ])->assertStatus(409)->assertJsonPath('problems.0.type', 'unavailable');
});

it('старый QR-код после перегенерации не работает', function () {
    $table = DiningTable::factory()->create();
    $old = $table->qr_token;

    app(TableService::class)->regenerateQr($table);

    $this->get(route('guest.menu', $old))->assertNotFound();
});

/** Гость заказывает по QR и получает cookie телефона — дальше запросы идут с ней. */
function placeQrOrder(DiningTable $table, array $quantities, ?string $comment = null): Order
{
    $items = collect($quantities)->map(function (int $quantity, int $dishId) {
        return ['dish_id' => $dishId, 'quantity' => $quantity, 'price' => Dish::findOrFail($dishId)->currentPrice()];
    })->values()->all();

    $response = test()->postJson(route('guest.orders.store', $table->qr_token), compact('items', 'comment'))->assertCreated();
    test()->withCredentials()->withCookie('guest_device', $response->getCookie('guest_device')->getValue());

    return Order::latest('id')->firstOrFail();
}

/** @param array<int, int> $quantities item id => новое количество */
function changeQrOrder(Order $order, array $quantities, ?string $comment = null, int $batch = 1): TestResponse
{
    return test()->putJson(route('guest.order.update', [$order->public_token, $batch]), [
        'items' => collect($quantities)->map(fn (int $q, int $id) => ['id' => $id, 'quantity' => $q])->values()->all(),
        'comment' => $comment,
    ]);
}

it('гость меняет количество, убирает блюдо и правит комментарий до подтверждения', function () {
    Event::fake([WaiterAlert::class]);
    [$palaw, $tea] = Dish::factory()->count(2)->create(['price' => 5000]);
    $order = placeQrOrder(DiningTable::factory()->create(), [$palaw->id => 1, $tea->id => 2], 'без лука');
    [$first, $second] = $order->items;

    changeQrOrder($order, [$first->id => 3, $second->id => 0], 'без перца')
        ->assertOk()
        ->assertJsonPath('editable.0.items.0.quantity', 3)
        ->assertJsonCount(1, 'items');

    expect($first->fresh())->quantity->toBe(3)->comment->toBe('без перца')->guest_edited_at->not->toBeNull()
        ->and($second->fresh())->status->toBe(OrderItemStatus::Removed)->removed_reason->toBe('guest_removed')
        ->and($order->fresh()->guest_comment)->toBe('без перца');
    Event::assertDispatched(WaiterAlert::class, fn (WaiterAlert $e) => $e->type === 'qr_changed' && $e->batch === 1);
});

it('правка комментария одной отправки не трогает комментарий другой', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();
    placeQrOrder($table, [$dish->id => 1], 'без лука');
    $order = placeQrOrder($table, [$dish->id => 1], 'без соли');
    $firstBatchItem = $order->items()->where('batch', 1)->sole();
    test()->withCredentials()->withCookie('guest_device', 'one-phone');
    $order->items()->update(['guest_key' => hash('sha256', 'one-phone')]);

    changeQrOrder($order, [$firstBatchItem->id => 1], 'поострее')->assertOk();

    expect($order->fresh()->guest_comment)->toBe("поострее\nбез соли");
});

it('отмена всех блюд закрывает QR-заказ и освобождает стол', function () {
    $dish = Dish::factory()->create();
    $order = placeQrOrder(DiningTable::factory()->create(), [$dish->id => 1], 'без лука');

    changeQrOrder($order, [$order->items->first()->id => 0])->assertOk()->assertJsonPath('status', 'cancelled');

    expect($order->fresh())->status->toBe(OrderStatus::Cancelled)->closed_at->not->toBeNull()->guest_comment->toBeNull();
});

it('отмена всех блюд гостя не закрывает стол, открытый официантом', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();
    $this->actingAs(staff(SystemRole::Waiter))->post(route('waiter.open', $table));
    $order = placeQrOrder($table, [$dish->id => 1]);

    changeQrOrder($order, [$order->items->first()->id => 0])->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Open);
});

it('после подтверждения официантом гость не может изменить заказ', function () {
    $dish = Dish::factory()->create();
    $order = placeQrOrder(DiningTable::factory()->create(), [$dish->id => 2]);
    $this->actingAs(staff(SystemRole::Waiter))->post(route('waiter.qr.confirm', [$order, 1]));
    $item = $order->items()->sole();

    changeQrOrder($order, [$item->id => 0])->assertStatus(409);

    expect($item->fresh())->status->toBe(OrderItemStatus::Sent)->quantity->toBe(2);
});

it('отклоняет правку с устаревшим списком позиций', function () {
    [$first, $second] = Dish::factory()->count(2)->create();
    $order = placeQrOrder(DiningTable::factory()->create(), [$first->id => 1, $second->id => 1]);
    $item = $order->items->first();

    changeQrOrder($order, [$item->id => 5])->assertStatus(409);

    expect($item->fresh()->quantity)->toBe(1);
});

it('с другого телефона чужой заказ не изменить и не видно, что менять', function (?string $cookie) {
    $dish = Dish::factory()->create();
    $order = placeQrOrder(DiningTable::factory()->create(), [$dish->id => 1]);
    $item = $order->items->first();
    $this->defaultCookies = $cookie ? ['guest_device' => $cookie] : [];

    changeQrOrder($order, [$item->id => 0])->assertNotFound();
    $this->getJson(route('guest.order.status', $order->public_token))->assertJsonCount(0, 'editable');

    expect($item->fresh()->status)->toBe(OrderItemStatus::Pending);
})->with(['чужой телефон' => 'another-phone', 'без cookie' => null]);

it('не даёт добавить порцию блюда, которое попало в стоп или подорожало, но разрешает убавить', function (Closure $change) {
    $dish = Dish::factory()->create(['price' => 5000]);
    $order = placeQrOrder(DiningTable::factory()->create(), [$dish->id => 2]);
    $item = $order->items->first();
    $change($dish);

    $this->getJson(route('guest.order.status', $order->public_token))->assertJsonPath('editable.0.items.0.can_increase', false);
    changeQrOrder($order, [$item->id => 3])->assertJsonValidationErrors('items');
    changeQrOrder($order, [$item->id => 1])->assertOk();

    expect($item->fresh())->quantity->toBe(1)->price->toBe(5000);
})->with([
    'стоп-лист' => [fn (Dish $d) => StopListEntry::create(['stoppable_type' => 'dish', 'stoppable_id' => $d->id, 'mode' => StopMode::Manual->value])],
    'новая цена' => [fn (Dish $d) => $d->update(['price' => 6000])],
]);

it('отклоняет недопустимое количество', function (int $quantity) {
    $dish = Dish::factory()->create();
    $order = placeQrOrder(DiningTable::factory()->create(), [$dish->id => 1]);

    changeQrOrder($order, [$order->items->first()->id => $quantity])->assertJsonValidationErrors('items.0.quantity');
})->with([-1, 31]);

it('показывает в меню ссылку на заказ только телефону, который заказывал', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();
    $order = placeQrOrder($table, [$dish->id => 1]);

    $this->getJson(route('guest.menu.json', $table->qr_token))
        ->assertJsonPath('my_order_url', route('guest.order', $order->public_token));

    $this->defaultCookies = [];
    $this->getJson(route('guest.menu.json', $table->qr_token))->assertJsonPath('my_order_url', null);
});

it('отмена самим гостем не считается удалённым блюдом официанта', function () {
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();
    $waiter = staff(SystemRole::Waiter);
    $this->actingAs($waiter)->post(route('waiter.open', $table));
    $order = placeQrOrder($table, [$dish->id => 2]);

    changeQrOrder($order, [$order->items->first()->id => 0])->assertOk();

    expect(app(ReportRepository::class)->removedByWaiter(now()->subDay(), now()->addDay()))->toBeEmpty();
});

/** Позвать официанта со страницы заказа. */
function callWaiter(Order $order, string $type, ?string $comment = null): TestResponse
{
    return test()->postJson(route('guest.order.call', $order->public_token), compact('type', 'comment'));
}

it('гость зовёт официанта, и просьба видна гостю и официанту', function (string $type) {
    Event::fake([WaiterAlert::class]);
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);

    callWaiter($order, $type, 'салфетки')->assertNoContent();

    $this->getJson(route('guest.order.status', $order->public_token))
        ->assertJsonPath('can_call', true)
        ->assertJsonPath('calls', [['type' => $type, 'comment' => 'салфетки']]);
    $this->actingAs(staff(SystemRole::Waiter))->get(route('waiter.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('orders.0.calls.0.type', $type));
    Event::assertDispatched(WaiterAlert::class, fn (WaiterAlert $e) => $e->type === 'call' && $e->orderId === $order->id);
})->with(['bill', 'other']);

it('повторный вызов того же типа обновляет комментарий и снова сигналит официанту', function () {
    Event::fake([WaiterAlert::class]);
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);

    callWaiter($order, 'other', 'вода');
    callWaiter($order, 'other', 'две воды');

    expect($order->openCalls()->sole()->comment)->toBe('две воды');
    Event::assertDispatchedTimes(WaiterAlert::class, 3); // заказ и два вызова
});

it('не принимает вызов по закрытому заказу', function () {
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);
    $order->update(['status' => OrderStatus::Paid->value]);

    callWaiter($order, 'bill')->assertStatus(409);

    expect(WaiterCall::count())->toBe(0);
});

it('отклоняет неизвестный тип и слишком длинный комментарий вызова', function () {
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);

    callWaiter($order, 'taxi', str_repeat('а', 201))->assertJsonValidationErrors(['type', 'comment']);
});

it('официант отмечает просьбу выполненной', function () {
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);
    callWaiter($order, 'other');
    $waiter = staff(SystemRole::Waiter);

    $this->actingAs($waiter)->post(route('waiter.calls.done', WaiterCall::sole()))->assertRedirect();

    expect(WaiterCall::sole())->resolved_at->not->toBeNull()->resolved_by->toBe($waiter->id)
        ->and($order->openCalls()->count())->toBe(0);
});

it('чужой официант не может закрыть просьбу за столом коллеги', function () {
    $table = DiningTable::factory()->create();
    $this->actingAs(staff(SystemRole::Waiter))->post(route('waiter.open', $table));
    $order = placeQrOrder($table, [Dish::factory()->create()->id => 1]);
    callWaiter($order, 'other');

    $this->actingAs(staff(SystemRole::Waiter))->post(route('waiter.calls.done', WaiterCall::sole()))->assertForbidden();

    expect(WaiterCall::sole()->resolved_at)->toBeNull();
});

it('запрос счёта официантом закрывает просьбу о счёте, но не другие', function () {
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);
    callWaiter($order, 'bill');
    callWaiter($order, 'other');
    $waiter = staff(SystemRole::Waiter);
    // QR-заказ сначала подтверждён: с неподтверждёнными позициями счёт не запрашивается.
    $this->actingAs($waiter)->post(route('waiter.qr.confirm', [$order, 1]))->assertSessionHasNoErrors();

    $this->post(route('waiter.bill', $order))->assertSessionHasNoErrors();

    expect($order->openCalls()->pluck('type')->all())->toBe([WaiterCallType::Other]);
});

it('оплата счёта закрывает все просьбы гостя', function () {
    $order = placeQrOrder(DiningTable::factory()->create(), [Dish::factory()->create()->id => 1]);
    $this->actingAs(staff(SystemRole::Waiter))->post(route('waiter.qr.confirm', [$order, 1]));
    callWaiter($order, 'other');

    $this->actingAs(staff(SystemRole::Cashier))->post(route('cashier.pay', $order), ['method' => 'cash']);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->openCalls()->count())->toBe(0);
});
