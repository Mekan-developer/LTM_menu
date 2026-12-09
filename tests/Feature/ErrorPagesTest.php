<?php

use App\Models\DiningTable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('показывает гостю с устаревшим QR-кодом оформленную страницу, а не голый 404', function () {
    $this->get(route('guest.menu', 'old-qr-code'))
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('guest', true));
});

it('для сотрудника страница ошибки ведёт на главную, а не просит отсканировать QR', function () {
    $this->get('/net-takoy-stranicy')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('guest', false));
});

it('отвечает JSON на запросы приложения и фоновые запросы страницы', function () {
    $table = DiningTable::factory()->create();

    $this->getJson(route('guest.menu.json', 'old-qr-code'))->assertNotFound()->assertJsonStructure(['message']);
    $this->getJson('/api/no-such-endpoint')->assertNotFound()->assertJsonStructure(['message']);
    $this->getJson(route('guest.menu.json', $table->qr_token))->assertOk();
});

it('при истёкшей сессии или лимите запросов возвращает на страницу с сообщением', function (Throwable $error, string $key) {
    Route::middleware('web')->post('/_probe', fn () => throw $error);

    $this->withHeader('X-Inertia', 'true')
        ->post('/_probe')
        ->assertRedirect()
        ->assertSessionHas('error', __($key));
})->with([
    'сессия истекла' => [new TokenMismatchException, 'crm.errors.expired'],
    'слишком часто' => [new ThrottleRequestsException, 'crm.errors.too_many'],
]);
