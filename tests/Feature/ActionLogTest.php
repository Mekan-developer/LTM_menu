<?php

use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\Dish;
use App\Services\ActionLogger;
use Inertia\Testing\AssertableInertia as Assert;

/** Запись журнала с нужным временем — как её оставил бы сервис. */
function logEntry(string $action, array $attributes = []): ActionLog
{
    $createdAt = $attributes['created_at'] ?? now();
    unset($attributes['created_at']);

    $log = ActionLog::create(['action' => $action, ...$attributes]);
    $log->forceFill(['created_at' => $createdAt])->save();

    return $log;
}

it('журнал фильтруется по действию, сотруднику и датам; перепутанные даты меняются местами', function () {
    $owner = staff(SystemRole::Owner);
    $cashier = staff(SystemRole::Cashier);
    logEntry(ActionLogger::PAYMENT_CANCELLED, ['user_id' => $cashier->id, 'created_at' => now()->subDays(3)]);
    $wanted = logEntry(ActionLogger::PAYMENT_CANCELLED, ['user_id' => $cashier->id, 'created_at' => now()->subDay()]);
    logEntry(ActionLogger::PAYMENT_CANCELLED, ['user_id' => $owner->id, 'created_at' => now()->subDay()]);
    logEntry(ActionLogger::DISCOUNT_APPLIED, ['user_id' => $cashier->id, 'created_at' => now()->subDay()]);

    $day = now()->subDay()->toDateString();
    $this->actingAs($owner)->get(route('logs.index', [
        'action' => ActionLogger::PAYMENT_CANCELLED, 'user' => $cashier->id, 'from' => now()->toDateString(), 'to' => $day,
    ]))->assertInertia(fn (Assert $page) => $page
        ->has('logs', 1)
        ->where('logs.0.id', $wanted->id)
        ->where('filters.from', $day)
        ->where('authors', fn ($authors) => collect($authors)->pluck('id')->sort()->values()->all() === collect([$owner->id, $cashier->id])->sort()->values()->all()));

    // Испорченный адрес не ломает журнал — неверный фильтр просто не применяется.
    $this->get(route('logs.index', ['user' => 'abc', 'from' => '2026-02-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('logs', 4)->where('filters.user', null));
});

it('журнал показывает имена вместо номеров и ссылку на заказ', function () {
    $from = staff(SystemRole::Waiter, ['name' => 'Мерген']);
    $to = staff(SystemRole::Waiter, ['name' => 'Айгуль']);
    $dish = Dish::factory()->create(['name_ru' => 'Манты']);

    logEntry(ActionLogger::TABLE_TRANSFERRED, ['subject_type' => 'order', 'subject_id' => 77, 'payload' => ['from' => $from->id, 'to' => $to->id]]);
    logEntry(ActionLogger::STOP_REMOVED, ['payload' => ['type' => 'dish', 'id' => $dish->id]]);

    $this->actingAs(staff(SystemRole::Owner))->get(route('logs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canOrders', true)
            ->where('logs.0.subject', 'Манты')
            ->where('logs.1.order_id', 77)
            ->where('logs.1.payload.from', 'Мерген')
            ->where('logs.1.payload.to', 'Айгуль'));
});
