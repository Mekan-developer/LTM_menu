<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\Delivery;
use App\Models\Dish;
use App\Models\Guest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\SettingsService;
use Illuminate\Support\Str;

/** Следующие запросы — от приложения этого клиента. */
function asClient(Guest $guest)
{
    app('auth')->forgetGuards();

    return test()->withToken($guest->createToken('app')->plainTextToken);
}

/** @return array<string, mixed> */
function appOrder(Dish $dish, array $override = []): array
{
    return [
        'request_id' => (string) Str::uuid(),
        'type' => 'delivery', 'name' => 'Мерет', 'address' => 'ул. Примерная, 1', 'method' => 'cash',
        'items' => [['dish_id' => $dish->id, 'quantity' => 2, 'price' => $dish->price]],
        ...$override,
    ];
}

function placeAppOrder(Guest $guest, array $override = []): Order
{
    $dish = Dish::factory()->create(['price' => 4500]);
    asClient($guest)->postJson(route('api.orders.store'), appOrder($dish, $override))->assertCreated();

    return Order::query()->with('delivery')->latest('id')->firstOrFail();
}

it('отдаёт настройки доставки и часы приёма заказов', function () {
    $this->travelTo(now()->setTime(12, 0));
    app(SettingsService::class)->update([
        'restaurant_phone' => '+993 12 000000', 'delivery_fee' => 2000,
        'delivery_open_from' => '10:00', 'delivery_open_until' => '22:00',
    ]);

    $this->getJson(route('api.config'))->assertOk()
        ->assertJsonPath('phone', '+993 12 000000')
        ->assertJsonPath('delivery', [
            'enabled' => true, 'fee' => 2000, 'open_from' => '10:00', 'open_until' => '22:00', 'is_open' => true,
        ])
        ->assertJsonPath('sms_code.length', 5);
});

it('отдаёт меню без выключенных блюд', function () {
    $dish = Dish::factory()->create();
    Dish::factory()->create(['category_id' => $dish->category_id, 'is_active' => false]);

    $this->getJson(route('api.menu'))->assertOk()
        ->assertJsonCount(1, 'menu.0.dishes')
        ->assertJsonPath('menu.0.dishes.0.id', $dish->id)
        ->assertJsonStructure(['version']);
});

it('отдаёт в меню ссылку на картинку для блюд без фото', function () {
    $this->getJson(route('api.menu'))->assertOk()
        ->assertJsonPath('logo', asset('assets/icons/logo.webp'));

    expect(public_path('assets/icons/logo.webp'))->toBeFile();
});

it('создаёт заказ, который ждёт звонка администратора, с телефоном из токена', function () {
    $guest = Guest::factory()->create(['phone' => '+99365111111']);
    $dish = Dish::factory()->create(['price' => 4500]);

    asClient($guest)->postJson(route('api.orders.store'), appOrder($dish, [
        'phone' => '+99365999999', 'delivery_fee' => 0,
        'entrance' => '2', 'floor' => '3', 'apartment' => '15', 'landmark' => 'у аптеки',
        'latitude' => 37.95, 'longitude' => 58.38, 'change_from' => 20000,
    ]))
        ->assertCreated()
        ->assertJsonPath('status', 'new')
        ->assertJsonPath('can_cancel', true)
        ->assertJsonPath('phone', '+99365111111')
        ->assertJsonPath('delivery_fee', 1500)
        ->assertJsonPath('total', 10500)
        ->assertJsonPath('apartment', '15')
        ->assertJsonPath('latitude', 37.95)
        ->assertJsonPath('change_from', 20000);

    $order = Order::query()->with('delivery')->sole();

    expect($order->source)->toBe(OrderSource::App)
        ->and($order->guest_id)->toBe($guest->id)
        ->and($order->delivery->status)->toBe(DeliveryStatus::New)
        ->and($order->delivery->longitude)->toBe(58.38)
        ->and($order->events()->sole()->by_guest)->toBeTrue()
        ->and($order->events()->sole()->user_id)->toBeNull();
});

it('не сохраняет адресные поля у самовывоза и сдачу при оплате картой', function () {
    $order = placeAppOrder(Guest::factory()->create(), [
        'type' => 'pickup', 'method' => 'card', 'apartment' => '15', 'latitude' => 37.9, 'longitude' => 58.3, 'change_from' => 20000,
    ]);

    expect($order->delivery_fee)->toBe(0)
        ->and($order->delivery->only(['address', 'apartment', 'latitude', 'change_from']))
        ->toBe(['address' => null, 'apartment' => null, 'latitude' => null, 'change_from' => null]);
});

it('на повторный запрос с тем же request_id возвращает тот же заказ', function () {
    $guest = Guest::factory()->create();
    $dish = Dish::factory()->create();
    $payload = appOrder($dish);
    asClient($guest)->postJson(route('api.orders.store'), $payload)->assertCreated();
    $dish->update(['price' => $dish->price + 100]);

    $this->postJson(route('api.orders.store'), $payload)
        ->assertOk()->assertJsonPath('number', Order::query()->sole()->id);
});

it('одинаковый request_id разных клиентов создаёт разные заказы', function () {
    $dish = Dish::factory()->create();
    $payload = appOrder($dish);

    asClient(Guest::factory()->create())->postJson(route('api.orders.store'), $payload)->assertCreated();
    asClient(Guest::factory()->create())->postJson(route('api.orders.store'), $payload)->assertCreated();

    expect(Order::query()->count())->toBe(2);
});

it('не создаёт заново заказ, который ресторан удалил в корзину', function () {
    $guest = Guest::factory()->create();
    $payload = appOrder(Dish::factory()->create());
    asClient($guest)->postJson(route('api.orders.store'), $payload)->assertCreated();
    Order::query()->sole()->delete();

    $this->postJson(route('api.orders.store'), $payload)->assertConflict();

    expect(Order::withTrashed()->count())->toBe(1);
});

it('возвращает 409, если цена в приложении устарела', function () {
    $dish = Dish::factory()->create(['price' => 12000]);

    asClient(Guest::factory()->create())
        ->postJson(route('api.orders.store'), appOrder($dish, [
            'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => 9000]],
        ]))
        ->assertConflict()->assertJsonPath('problems.0.type', 'price_changed');

    expect(Order::query()->count())->toBe(0);
});

it('отклоняет неполный заказ', function (array $override, string $field) {
    $dish = Dish::factory()->create();

    asClient(Guest::factory()->create())
        ->postJson(route('api.orders.store'), appOrder($dish, $override))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'без request_id' => [['request_id' => null], 'request_id'],
    'request_id не uuid' => [['request_id' => '123'], 'request_id'],
    'доставка без адреса' => [['address' => null], 'address'],
    'широта без долготы' => [['latitude' => 37.9], 'longitude'],
    'точка вне карты' => [['latitude' => 137.9, 'longitude' => 58.3], 'latitude'],
    'пустая корзина' => [['items' => []], 'items'],
]);

it('не принимает заказ, когда доставка через интернет выключена', function () {
    app(SettingsService::class)->update(['online_delivery' => false]);

    asClient(Guest::factory()->create())
        ->postJson(route('api.orders.store'), appOrder(Dish::factory()->create()))
        ->assertUnprocessable()->assertJsonValidationErrors('order');
});

it('принимает заказы клиентов только в часы работы', function (string $from, string $until, string $time, int $status) {
    $this->travelTo(now()->setTimeFromTimeString($time));
    app(SettingsService::class)->update(['delivery_open_from' => $from, 'delivery_open_until' => $until]);

    asClient(Guest::factory()->create())
        ->postJson(route('api.orders.store'), appOrder(Dish::factory()->create()))
        ->assertStatus($status);
})->with([
    'днём внутри часов' => ['10:00', '22:00', '10:00', 201],
    'до открытия' => ['10:00', '22:00', '09:59', 422],
    'в минуту закрытия' => ['10:00', '22:00', '22:00', 422],
    'после полуночи' => ['10:00', '02:00', '01:30', 201],
    'ночной перерыв' => ['10:00', '02:00', '03:00', 422],
    'часы не заданы' => ['', '', '03:00', 201],
]);

it('те же часы действуют на странице /delivery, но не на заказ по звонку', function () {
    $this->travelTo(now()->setTime(23, 0));
    app(SettingsService::class)->update(['delivery_open_from' => '10:00', 'delivery_open_until' => '22:00']);
    $dish = Dish::factory()->create();
    $order = ['type' => 'pickup', 'name' => 'Aýna', 'phone' => '65111111', 'method' => 'cash'];

    $this->postJson(route('guest.delivery.store'), [...$order, 'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => $dish->price]]])
        ->assertUnprocessable()->assertJsonValidationErrors('order');
    $this->actingAs(staff(SystemRole::HallAdmin))
        ->post(route('deliveries.store'), [...$order, 'items' => [['dish_id' => $dish->id, 'quantity' => 1]]])
        ->assertSessionHasNoErrors();
});

it('показывает клиенту только его заказы доставки', function () {
    $guest = Guest::factory()->create();
    $own = placeAppOrder($guest);
    $foreign = placeAppOrder(Guest::factory()->create());

    asClient($guest)->getJson(route('api.orders.index'))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.token', $own->public_token);
    $this->getJson(route('api.orders.show', $own->public_token))->assertOk()->assertJsonPath('number', $own->id);
    $this->getJson(route('api.orders.show', $foreign->public_token))->assertNotFound();
    $this->postJson(route('api.orders.cancel', $foreign->public_token))->assertNotFound();

    expect($foreign->delivery->fresh()->status)->toBe(DeliveryStatus::New);
});

it('клиент отменяет заказ, пока его не приняли', function () {
    $guest = Guest::factory()->create();
    $order = placeAppOrder($guest);

    asClient($guest)->postJson(route('api.orders.cancel', $order->public_token))
        ->assertOk()
        ->assertJsonPath('status', 'cancelled')
        ->assertJsonPath('can_cancel', false)
        ->assertJsonCount(1, 'items');

    $item = $order->items()->sole();
    $event = $order->events()->latest('id')->first();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($item->status)->toBe(OrderItemStatus::Removed)
        ->and($item->removed_reason)->toBe(OrderItem::REMOVED_BY_GUEST)
        ->and($event->by_guest)->toBeTrue()
        ->and($event->user_id)->toBeNull()
        ->and(ActionLog::query()->count())->toBe(0);
});

it('не даёт отменить принятый заказ', function () {
    $guest = Guest::factory()->create();
    $order = placeAppOrder($guest);
    $this->actingAs(staff(SystemRole::HallAdmin), 'web')
        ->post(route('deliveries.action', $order->delivery), ['action' => 'accept'])->assertSessionHasNoErrors();

    asClient($guest)->postJson(route('api.orders.cancel', $order->public_token))->assertConflict();

    expect($order->delivery->fresh()->status)->toBe(DeliveryStatus::Accepted);
});

it('показывает клиенту имя курьера, только пока тот везёт заказ', function () {
    $guest = Guest::factory()->create();
    $order = placeAppOrder($guest);
    $courier = staff(SystemRole::Courier, ['name' => 'Мурад']);
    $order->delivery->update(['courier_id' => $courier->id, 'status' => DeliveryStatus::Ready]);

    asClient($guest)->getJson(route('api.orders.show', $order->public_token))->assertJsonPath('courier', null);

    $order->delivery->update(['status' => DeliveryStatus::OnWay]);

    $this->getJson(route('api.orders.show', $order->public_token))->assertJsonPath('courier', ['name' => 'Мурад']);
});

it('курьер видит подробный адрес, точку и сдачу', function () {
    $order = placeAppOrder(Guest::factory()->create(), [
        'apartment' => '15', 'latitude' => 37.95, 'longitude' => 58.38, 'change_from' => 20000,
    ]);
    $courier = staff(SystemRole::Courier);
    Delivery::query()->whereKey($order->delivery->id)->update(['courier_id' => $courier->id]);

    $this->actingAs($courier, 'web')->get(route('courier.index'))
        ->assertInertia(fn ($page) => $page
            ->where('deliveries.0.apartment', '15')
            ->where('deliveries.0.latitude', 37.95)
            ->where('deliveries.0.change_from', 20000)
            ->where('deliveries.0.source', 'app'));
});

it('сохраняет и очищает часы приёма заказов в настройках', function () {
    $owner = staff(SystemRole::Owner);
    $settings = fn (array $values) => [...app(SettingsService::class)->all(), 'delivery_fee' => '15', ...$values];

    $this->actingAs($owner)->put(route('settings.update'), $settings(['delivery_open_from' => '10:00', 'delivery_open_until' => '22:00']))
        ->assertSessionHasNoErrors();
    expect(app(SettingsService::class)->get('delivery_open_from'))->toBe('10:00');

    $this->put(route('settings.update'), $settings(['delivery_open_from' => '', 'delivery_open_until' => '']))
        ->assertSessionHasNoErrors();
    expect(app(SettingsService::class)->get('delivery_open_from'))->toBe('');
});

it('требует обе границы часов приёма заказов', function () {
    $this->actingAs(staff(SystemRole::Owner))
        ->put(route('settings.update'), [
            ...app(SettingsService::class)->all(), 'delivery_fee' => '15',
            'delivery_open_from' => '10:00', 'delivery_open_until' => '',
        ])
        ->assertSessionHasErrors('delivery_open_until');
});
