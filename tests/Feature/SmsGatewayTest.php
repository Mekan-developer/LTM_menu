<?php

use App\Jobs\SendSms;
use App\Services\Sms\AndroidSmsGateway;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config()->set('sms.driver', 'android');
    config()->set('sms.android', [
        'url' => 'http://192.168.1.50:8080/', 'username' => 'sms', 'password' => 'secret', 'timeout' => 10,
    ]);
    Http::preventStrayRequests();
});

it('передаёт SMS телефону-шлюзу', function () {
    Http::fake(['192.168.1.50:8080/message' => Http::response(['id' => '1'], 202)]);

    app(SmsGateway::class)->send('+99365111111', 'Код: 12345', 300);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://192.168.1.50:8080/message'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('sms:secret'))
        && $request->data() === [
            'textMessage' => ['text' => 'Код: 12345'], 'phoneNumbers' => ['+99365111111'], 'ttl' => 300,
        ]);
});

it('сообщает об ошибке, когда телефон отклоняет SMS', function () {
    Http::fake(['192.168.1.50:8080/message' => Http::response(status: 401)]);

    app(SmsGateway::class)->send('+99365111111', 'Код: 12345', 300);
})->throws(RequestException::class);

it('сообщает, что шлюз не настроен', function () {
    (new AndroidSmsGateway(null, null, null))->send('+99365111111', 'Код: 12345', 300);
})->throws(RuntimeException::class, 'SMS-шлюз не настроен');

it('без шлюза пишет SMS в лог при разработке', function () {
    Log::spy();

    (new LogSmsGateway(production: false))->send('+99365111111', 'Код: 12345', 300);

    Log::shouldHaveReceived('info')->once();
});

it('не пишет коды в лог на сервере', function () {
    Log::spy();

    (new LogSmsGateway(production: true))->send('+99365111111', 'Код: 12345', 300);

    Log::shouldNotHaveReceived('info');
});

it('считает шлюз подключённым только с адресом, логином и паролем', function (?string $url, ?string $password, bool $ready) {
    expect((new AndroidSmsGateway($url, 'sms', $password))->deliversToPhone())->toBe($ready);
})->with([
    'всё задано' => ['http://192.168.1.50:8080', 'secret', true],
    'нет адреса' => [null, 'secret', false],
    'нет пароля' => ['http://192.168.1.50:8080', '', false],
]);

it('не отправляет просроченный код из очереди', function () {
    Http::fake();

    app()->call([new SendSms(1, '12345', '+99365111111', 'Код: 12345', CarbonImmutable::now()->subSecond()), 'handle']);

    Http::assertNothingSent();
});
