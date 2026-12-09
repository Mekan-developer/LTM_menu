<?php

use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Services\ActionLogger;
use App\Services\SettingsService;

/**
 * Форма «Настроек» целиком, как её отправляет страница: числа из полей ввода приходят строками.
 *
 * @return array<string, mixed>
 */
function settingsForm(array $overrides = []): array
{
    $form = array_map(
        fn (mixed $value) => is_int($value) ? (string) $value : $value,
        app(SettingsService::class)->all(),
    );

    return [...$form, 'delivery_fee' => '15', ...$overrides];
}

it('изменение настроек попадает в журнал: только изменённые поля, было и стало', function () {
    $owner = staff(SystemRole::Owner);

    $this->actingAs($owner)->put(route('settings.update'), settingsForm([
        'discount_limit_k' => '25',
        'qr_confirmation' => false,
        'delivery_fee' => '20,50',
    ]))->assertSessionHasNoErrors();

    $log = ActionLog::where('action', ActionLogger::SETTINGS_CHANGED)->sole();
    expect($log->user_id)->toBe($owner->id)
        ->and($log->payload['changes'])->toBe([
            'discount_limit_k' => [10, 25],
            'qr_confirmation' => [true, false],
            'delivery_fee' => [1500, 2050],
        ])
        ->and(app(SettingsService::class)->get('discount_limit_k'))->toBe(25);

    // Повторное сохранение без изменений журнал не засоряет.
    $this->put(route('settings.update'), settingsForm(['delivery_fee' => '20,50']))->assertSessionHasNoErrors();
    expect(ActionLog::where('action', ActionLogger::SETTINGS_CHANGED)->count())->toBe(1);
});

it('телефон ресторана — только цифры и знаки номера', function (string $phone, bool $valid) {
    $response = $this->actingAs(staff(SystemRole::Owner))
        ->put(route('settings.update'), settingsForm(['restaurant_phone' => $phone]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('restaurant_phone');
})->with([
    'международный' => ['+993 (12) 12-34-56', true],
    'с буквами' => ['звоните Мерану', false],
    'только знаки' => ['+()--', false],
]);

it('ошибка называет поле по-человечески', function () {
    $this->actingAs(staff(SystemRole::Owner))
        ->put(route('settings.update'), settingsForm(['kitchen_warn_minutes' => '30', 'kitchen_late_minutes' => '20']))
        ->assertSessionHasErrors(['kitchen_late_minutes' => 'Поле порог «красный» на кухне должно быть больше 30.']);
});
