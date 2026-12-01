<?php

use App\Enums\SystemRole;
use App\Models\Guest;
use App\Models\PhoneVerificationCode;
use App\Services\GuestService;
use App\Services\Sms\SmsGateway;

/** Вместо телефона-шлюза: запоминает отправленные SMS. */
function fakeSms(): object
{
    $gateway = new class implements SmsGateway
    {
        /** @var list<array{phone: string, text: string, ttl: int}> */
        public array $sent = [];

        public function deliversToPhone(): bool
        {
            return true;
        }

        public function send(string $phone, string $text, int $ttlSeconds): void
        {
            $this->sent[] = ['phone' => $phone, 'text' => $text, 'ttl' => $ttlSeconds];
        }

        public function lastCode(): string
        {
            preg_match('/\d+/', $this->sent[array_key_last($this->sent)]['text'], $match);

            return $match[0];
        }
    };
    app()->instance(SmsGateway::class, $gateway);

    return $gateway;
}

/** Запросить код и вернуть его из «полученной» SMS. */
function requestCode(object $sms, string $phone = '+99365111111'): string
{
    test()->postJson(route('api.auth.code'), ['phone' => $phone])->assertOk();

    return $sms->lastCode();
}

function wrongCode(string $code): string
{
    return $code === '00000' ? '11111' : '00000';
}

it('отправляет код на нормализованный номер и не хранит его открытым', function () {
    $this->freezeTime();
    $sms = fakeSms();

    $this->postJson(route('api.auth.code'), ['phone' => '8 65 11-11-11'])
        ->assertOk()
        ->assertExactJson(['resend_in' => 60, 'expires_in' => 300]);

    expect($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['phone'])->toBe('+99365111111')
        ->and($sms->sent[0]['ttl'])->toBe(300)
        ->and($sms->lastCode())->toHaveLength(5)
        ->and(PhoneVerificationCode::query()->sole()->code_hash)->not->toContain($sms->lastCode());
});

it('пишет SMS на языке приложения', function (string $language, string $text) {
    $sms = fakeSms();

    $this->withHeader('Accept-Language', $language)
        ->postJson(route('api.auth.code'), ['phone' => '65111111'])->assertOk();

    expect($sms->sent[0]['text'])->toStartWith($text);
})->with([
    'туркменский' => ['tk', 'Giriş kody:'],
    'русский' => ['ru-RU,ru;q=0.9', 'Код для входа:'],
]);

it('отклоняет номер не из Туркменистана', function () {
    $sms = fakeSms();

    $this->postJson(route('api.auth.code'), ['phone' => '+7 999 123-45-67'])
        ->assertUnprocessable()->assertJsonValidationErrors('phone');

    expect($sms->sent)->toBeEmpty();
});

it('выдаёт токен по верному коду и заводит гостя', function () {
    $code = requestCode(fakeSms());

    $token = $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code, 'name' => 'Мерет'])
        ->assertOk()
        ->assertJsonPath('guest.phone', '+99365111111')
        ->assertJsonPath('guest.name', 'Мерет')
        ->json('token');

    expect(Guest::query()->sole()->source)->toBe('app');
    $this->withToken($token)->getJson(route('api.orders.index'))->assertOk();
});

it('при входе не заводит второго гостя с тем же номером', function () {
    $guest = Guest::factory()->create(['phone' => '+99365111111', 'name' => 'Aýna']);
    $code = requestCode(fakeSms());

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code, 'name' => 'Другое имя'])
        ->assertOk()->assertJsonPath('guest.name', 'Aýna');

    expect(Guest::query()->count())->toBe(1)->and($guest->tokens()->count())->toBe(1);
});

it('не принимает неверный код', function () {
    $code = requestCode(fakeSms());

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => wrongCode($code)])
        ->assertUnprocessable()->assertJsonValidationErrors('code');

    expect(Guest::query()->count())->toBe(0);
});

it('после пяти неверных попыток отклоняет и верный код', function () {
    $code = requestCode(fakeSms());

    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => wrongCode($code)])->assertUnprocessable();
    }

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('не принимает код повторно', function () {
    $code = requestCode(fakeSms());
    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])->assertOk();

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])->assertUnprocessable();
});

it('не принимает просроченный код', function () {
    $code = requestCode(fakeSms());
    $this->travel(5)->minutes();
    $this->travel(1)->seconds();

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])->assertUnprocessable();
});

it('после нового кода прежний не действует', function () {
    $sms = fakeSms();
    $first = requestCode($sms);
    $this->travel(61)->seconds();

    do {
        $second = requestCode($sms);
        $this->travel(61)->seconds();
    } while ($second === $first);

    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $first])->assertUnprocessable();
});

it('не отправляет новый код раньше чем через минуту', function () {
    $this->freezeTime();
    $sms = fakeSms();
    requestCode($sms);
    $this->travel(20)->seconds();

    $this->postJson(route('api.auth.code'), ['phone' => '65111111'])
        ->assertTooManyRequests()->assertHeader('Retry-After', '40');

    $this->travel(40)->seconds();
    requestCode($sms);
    expect($sms->sent)->toHaveCount(2);
});

it('ограничивает число кодов на номер в сутки', function () {
    $sms = fakeSms();

    foreach (range(1, 5) as $n) {
        requestCode($sms);
        $this->travel(2)->minutes();
    }

    $this->postJson(route('api.auth.code'), ['phone' => '65111111'])->assertTooManyRequests();

    $this->travel(1)->days();
    requestCode($sms);
    expect($sms->sent)->toHaveCount(6);
});

it('ограничивает SMS в час с одного адреса и на всю систему', function (string $limit) {
    config()->set("sms.code.{$limit}", 2);
    $sms = fakeSms();
    requestCode($sms, '65000001');
    requestCode($sms, '65000002');

    $this->postJson(route('api.auth.code'), ['phone' => '65000003'])->assertTooManyRequests();

    expect($sms->sent)->toHaveCount(2);
})->with(['с адреса' => 'hourly_per_ip', 'на всю систему' => 'hourly_total']);

it('возвращает 401 без токена', function (string $method, string $route) {
    $this->json($method, route($route, ['publicToken' => 'x']))->assertUnauthorized();
})->with([
    'список заказов' => ['GET', 'api.orders.index'],
    'новый заказ' => ['POST', 'api.orders.store'],
    'один заказ' => ['GET', 'api.orders.show'],
    'отмена' => ['POST', 'api.orders.cancel'],
    'выход' => ['POST', 'api.auth.logout'],
]);

it('не пускает в API приложения по сессии сотрудника', function () {
    $this->actingAs(staff(SystemRole::Owner))->getJson(route('api.orders.index'))->assertUnauthorized();
});

it('не пускает токен клиента на экраны персонала', function () {
    $token = Guest::factory()->create()->createToken('app')->plainTextToken;

    $this->withToken($token)->get(route('deliveries.index'))->assertRedirect(route('login'));
});

it('при выходе отзывает токен только этого телефона', function () {
    $guest = Guest::factory()->create();
    $first = $guest->createToken('first')->plainTextToken;
    $second = $guest->createToken('second')->plainTextToken;

    $this->withToken($first)->postJson(route('api.auth.logout'))->assertNoContent();

    app('auth')->forgetGuards();
    $this->withToken($first)->getJson(route('api.orders.index'))->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($second)->getJson(route('api.orders.index'))->assertOk();
});

it('отзывает вход в приложение, когда сотрудник меняет номер или удаляет гостя', function (Closure $change) {
    $guest = Guest::factory()->create();
    $guest->createToken('app');

    $change(app(GuestService::class), $guest);

    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([
    'новый номер' => [fn (GuestService $s, Guest $g) => $s->update($g, ['phone' => '+99365999999'])],
    'удаление' => [fn (GuestService $s, Guest $g) => $s->delete($g)],
]);

it('оставляет вход в приложении, когда меняется только имя гостя', function () {
    $guest = Guest::factory()->create();
    $guest->createToken('app');

    app(GuestService::class)->update($guest, ['name' => 'Новое имя']);

    expect($guest->tokens()->count())->toBe(1);
});
