<?php

use App\Enums\GuestEventType;
use App\Enums\SystemRole;
use App\Jobs\SendSms;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Guest;
use App\Models\User;
use App\Notifications\GuestActivity;
use App\Services\ReviewService;
use App\Services\StaffNotificationService;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/** @return list<string> типы уведомлений сотрудника */
function notificationTypes(User $user): array
{
    return $user->notifications()->pluck('type')->all();
}

function appDeliveryOrder(?Guest $guest = null): string
{
    $dish = Dish::factory()->create(['price' => 4500]);
    app('auth')->forgetGuards();

    $token = test()->withToken(($guest ?? Guest::factory()->create())->createToken('app')->plainTextToken)
        ->postJson(route('api.orders.store'), [
            'request_id' => (string) Str::uuid(), 'type' => 'delivery', 'name' => 'Мерет', 'address' => 'ул. 1',
            'method' => 'cash', 'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => 4500]],
        ])->assertCreated()->json('token');
    app('auth')->forgetGuards();

    return $token;
}

it('сообщает о заказе из приложения только тем, кто видит доставку или заказы', function () {
    $owner = staff(SystemRole::Owner);
    $admin = staff(SystemRole::HallAdmin);
    $accountant = staff(SystemRole::Accountant);
    $cook = staff(SystemRole::Cook);
    $dismissed = staff(SystemRole::HallAdmin, ['is_active' => false]);

    appDeliveryOrder();

    expect(notificationTypes($owner))->toBe(['delivery_new'])
        ->and(notificationTypes($admin))->toBe(['delivery_new'])
        ->and(notificationTypes($accountant))->toBe(['delivery_new'])
        ->and(notificationTypes($cook))->toBe([])
        ->and(notificationTypes($dismissed))->toBe([]);
});

it('показывает в ленте счётчики только доступных разделов', function (SystemRole $role, array $sections) {
    $user = staff($role);
    appDeliveryOrder();

    $this->actingAs($user, 'web')->getJson(route('notifications.index'))->assertOk()
        ->assertJsonPath('unread', 1)
        ->assertJsonPath('sections', $sections)
        ->assertJsonPath('items.0.data.name', 'Мерет')
        ->assertJsonPath('items.0.read', false);
})->with([
    'администратор' => [SystemRole::HallAdmin, ['deliveries' => 1, 'orders' => 1]],
    'бухгалтер' => [SystemRole::Accountant, ['orders' => 1]],
]);

it('сообщает о заказе со страницы доставки, но не о заказе по звонку', function () {
    $owner = staff(SystemRole::Owner);
    $dish = Dish::factory()->create();
    $order = ['type' => 'pickup', 'name' => 'Aýna', 'phone' => '65111111', 'method' => 'cash'];

    $this->actingAs($owner)->post(route('deliveries.store'), [...$order, 'items' => [['dish_id' => $dish->id, 'quantity' => 1]]])
        ->assertSessionHasNoErrors();
    expect(notificationTypes($owner))->toBe([]);

    $this->postJson(route('guest.delivery.store'), [...$order, 'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => $dish->price]]])
        ->assertCreated();
    expect(notificationTypes($owner))->toBe(['delivery_new']);
});

it('сообщает об отмене заказа клиентом', function () {
    $owner = staff(SystemRole::Owner);
    $guest = Guest::factory()->create();
    $token = appDeliveryOrder($guest);

    $this->withToken($guest->createToken('app')->plainTextToken)
        ->postJson(route('api.orders.cancel', $token))->assertOk();

    expect(notificationTypes($owner))->toContain('delivery_cancelled');
});

it('сообщает о новом клиенте приложения только при первом входе', function () {
    $owner = staff(SystemRole::Owner);
    config()->set('sms.driver', 'android');
    config()->set('sms.android', ['url' => 'http://phone:8080', 'username' => 'u', 'password' => 'p', 'timeout' => 5]);
    Queue::fake();

    foreach (range(1, 2) as $login) {
        $this->postJson(route('api.auth.code'), ['phone' => '65111111'])->assertOk();
        $code = Queue::pushed(SendSms::class)->last()->code;
        $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])->assertOk();
        $this->travel(2)->minutes();
    }

    // Шлюз подключён — про код сообщать нечего.
    expect(notificationTypes($owner))->toBe(['guest_new']);
});

it('без шлюза сообщает о коде только тем, у кого есть «Настройки», и не кладёт код в уведомление', function () {
    config()->set('sms.driver', 'log');
    $owner = staff(SystemRole::Owner);
    $admin = staff(SystemRole::HallAdmin);

    $this->postJson(route('api.auth.code'), ['phone' => '65111111'])->assertOk();

    expect(notificationTypes($owner))->toBe(['sms_code'])
        ->and($owner->notifications()->sole()->data)->toBe(['phone' => '+99365111111'])
        ->and(notificationTypes($admin))->toBe([]);
});

it('о неотправленной SMS сообщает один раз, а не после каждой попытки', function () {
    config()->set('sms.driver', 'android');
    config()->set('sms.android', ['url' => 'http://phone:8080', 'username' => 'u', 'password' => 'p', 'timeout' => 5]);
    Http::preventStrayRequests();
    Http::fake(['phone:8080/message' => Http::response(status: 500)]);
    Queue::fake();
    $owner = staff(SystemRole::Owner);
    $this->postJson(route('api.auth.code'), ['phone' => '65111111'])->assertOk();
    $job = Queue::pushed(SendSms::class)->sole();

    foreach (range(1, 3) as $attempt) {
        rescue(fn () => app()->call([$job, 'handle']), report: false);
    }

    expect(notificationTypes($owner))->toBe(['sms_code']);
});

it('сообщает о брони с гостевой страницы', function () {
    $owner = staff(SystemRole::Owner);

    $this->post(route('guest.booking.store'), [
        'date' => now()->addDay()->toDateString(), 'time' => '19:00', 'guests_count' => 3,
        'name' => 'Aýna', 'phone' => '65111111',
    ])->assertSessionHasNoErrors();

    expect(notificationTypes($owner))->toBe(['booking_new']);
});

it('сообщает о QR-заказе и один раз о вызове официанта', function () {
    $waiter = staff(SystemRole::Waiter);
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create();

    $url = $this->postJson(route('guest.orders.store', $table->qr_token), [
        'items' => [['dish_id' => $dish->id, 'quantity' => 1, 'price' => $dish->price]],
    ])->assertCreated()->json('status_url');

    foreach (range(1, 2) as $press) {
        $this->postJson(route('guest.order.call', basename($url)), ['type' => 'bill'])->assertNoContent();
    }

    expect(notificationTypes($waiter))->toEqualCanonicalizing(['qr_order', 'waiter_call']);
});

it('сообщает о новом отзыве', function () {
    $owner = staff(SystemRole::Owner);
    $guest = Guest::factory()->create();
    $token = appDeliveryOrder($guest);
    $order = $guest->orders()->where('public_token', $token)->sole();
    $review = app(ReviewService::class)->createForOrder($order);

    app(ReviewService::class)->submit($review, 5, null);

    expect($owner->notifications()->where('type', 'review')->sole()->data['rating'])->toBe(5);
});

it('отмечает прочитанным раздел, одно уведомление или всё', function () {
    $owner = staff(SystemRole::Owner);
    $service = app(StaffNotificationService::class);
    $service->notify(GuestEventType::DeliveryOrdered, ['order_id' => 1]);
    $service->notify(GuestEventType::ReviewLeft, ['rating' => 4]);
    $service->notify(GuestEventType::GuestRegistered, ['guest_id' => 1]);
    $this->actingAs($owner);

    // Доставка прочитана — пропадает и из «Всех заказов».
    $this->postJson(route('notifications.read'), ['section' => 'deliveries'])->assertOk()
        ->assertJsonPath('unread', 2)->assertJsonMissingPath('sections.orders');

    $review = $owner->notifications()->where('type', 'review')->sole();
    $this->postJson(route('notifications.read'), ['id' => $review->id])->assertOk()->assertJsonPath('unread', 1);

    $this->postJson(route('notifications.read'), ['all' => true])->assertOk()->assertJsonPath('unread', 0);
});

it('не отмечает чужие уведомления', function () {
    $owner = staff(SystemRole::Owner);
    $admin = staff(SystemRole::HallAdmin);
    app(StaffNotificationService::class)->notify(GuestEventType::DeliveryOrdered, ['order_id' => 1]);

    $this->actingAs($admin)->postJson(route('notifications.read'), ['id' => $owner->notifications()->sole()->id])->assertOk();

    expect($owner->unreadNotifications()->count())->toBe(1);
});

it('отклоняет пустой запрос «прочитано»', function () {
    $this->actingAs(staff(SystemRole::Owner))->postJson(route('notifications.read'), [])
        ->assertUnprocessable()->assertJsonValidationErrors('id');
});

it('не показывает уведомления без входа и клиенту приложения', function (bool $withToken) {
    if ($withToken) {
        $this->withToken(Guest::factory()->create()->createToken('app')->plainTextToken);
    }

    $this->getJson(route('notifications.index'))->assertUnauthorized();
})->with(['без входа' => false, 'с токеном клиента' => true]);

it('принимает заказ, даже если уведомление не сохранилось', function () {
    staff(SystemRole::Owner);
    Exceptions::fake();
    Notification::shouldReceive('send')->once()->with(Mockery::any(), Mockery::type(GuestActivity::class))
        ->andThrow(new RuntimeException('notifications are down'));

    appDeliveryOrder();

    Exceptions::assertReported(RuntimeException::class);
});

it('удаляет уведомления старше месяца', function () {
    $owner = staff(SystemRole::Owner);
    $service = app(StaffNotificationService::class);
    $service->notify(GuestEventType::ReviewLeft, ['rating' => 5]);
    $this->travel(31)->days();
    $service->notify(GuestEventType::ReviewLeft, ['rating' => 4]);

    $service->prune();

    expect($owner->notifications()->sole()->data['rating'])->toBe(4);
});
