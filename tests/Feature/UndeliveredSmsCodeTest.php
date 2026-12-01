<?php

use App\Enums\SystemRole;
use App\Jobs\SendSms;
use App\Models\PhoneVerificationCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** Коды, которые владелец сейчас видит в «Настройках». */
function codesInSettings(): array
{
    return test()->actingAs(staff(SystemRole::Owner), 'web')->get(route('settings.edit'))
        ->assertOk()->viewData('page')['props']['sms']['codes'];
}

function useGateway(): void
{
    config()->set('sms.driver', 'android');
    config()->set('sms.android', [
        'url' => 'http://192.168.1.50:8080', 'username' => 'sms', 'password' => 'secret', 'timeout' => 10,
    ]);
    Http::preventStrayRequests();
}

function askForCode(string $phone = '65111111'): void
{
    test()->postJson(route('api.auth.code'), ['phone' => $phone])->assertOk();
}

/** Очередь выполняет отправку; ошибка шлюза здесь не должна ронять тест. */
function runQueuedSms(SendSms $job): void
{
    try {
        app()->call([$job, 'handle']);
    } catch (Throwable) {
        // очередь повторит попытку
    }
}

beforeEach(fn () => config()->set('sms.driver', 'log'));

it('без шлюза показывает в настройках код, которым клиент может войти', function () {
    Queue::fake(); // код виден, даже пока очередь не отработала
    askForCode();

    $codes = codesInSettings();

    expect($codes)->toHaveCount(1)->and($codes[0]['phone'])->toBe('+99365111111');
    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $codes[0]['code']])->assertOk();
});

it('хранит показываемый код зашифрованным', function () {
    askForCode();

    $stored = DB::table('phone_verification_codes')->value('undelivered_code');

    expect($stored)->not->toBe(PhoneVerificationCode::query()->sole()->undelivered_code);
});

it('убирает код из настроек после входа клиента', function () {
    askForCode();
    $code = codesInSettings()[0]['code'];
    $this->postJson(route('api.auth.verify'), ['phone' => '65111111', 'code' => $code])->assertOk();

    expect(codesInSettings())->toBe([])
        ->and(PhoneVerificationCode::query()->sole()->undelivered_code)->toBeNull();
});

it('не показывает код, которым уже нельзя войти', function (Closure $spoil) {
    askForCode();
    $spoil();

    expect(codesInSettings())->toBe([]);
})->with([
    'просрочен' => [fn () => test()->travel(6)->minutes()],
    'попытки исчерпаны' => [fn () => PhoneVerificationCode::query()->update(['attempts' => 5])],
]);

it('показывает только последний код номера', function () {
    askForCode();
    $this->travel(61)->seconds();
    askForCode();

    expect(codesInSettings())->toHaveCount(1)
        ->and(codesInSettings()[0]['id'])->toBe(PhoneVerificationCode::query()->max('id'));
});

it('не показывает код, который принял шлюз', function () {
    useGateway();
    Http::fake(['192.168.1.50:8080/message' => Http::response(status: 202)]);

    askForCode();

    expect(codesInSettings())->toBe([])
        ->and(PhoneVerificationCode::query()->sole()->undelivered_code)->toBeNull();
});

it('показывает код, пока шлюз не отвечает, и скрывает после удачного повтора', function () {
    useGateway();
    Queue::fake();
    askForCode();
    $job = Queue::pushed(SendSms::class)->sole();
    Http::fake(['192.168.1.50:8080/message' => Http::sequence()->pushStatus(500)->pushStatus(202)]);

    runQueuedSms($job);
    expect(codesInSettings())->toHaveCount(1);

    runQueuedSms($job);
    expect(codesInSettings())->toBe([]);
});

it('не показывает коды сотруднику без права «Настройки»', function () {
    askForCode();

    $this->actingAs(staff(SystemRole::HallAdmin), 'web')->get(route('settings.edit'))->assertForbidden();
});
