<?php

use App\Enums\StopMode;
use App\Enums\SystemRole;
use App\Models\Dish;
use App\Models\StopListEntry;

it('ставит на стоп до времени по Ашхабаду, в том числе на завтра', function () {
    $this->travelTo('2026-12-08 21:00:00');
    $dish = Dish::factory()->create();
    $this->actingAs(staff(SystemRole::Owner));

    $this->post(route('stop-list.store'), [
        'type' => 'dish', 'id' => $dish->id, 'mode' => 'until_time', 'until' => '2026-12-09 09:30',
    ])->assertSessionHasNoErrors();

    expect(StopListEntry::query()->sole()->until->toDateTimeString())->toBe('2026-12-09 09:30:00');
});

it('не ставит на стоп до прошедшего времени и объясняет почему', function () {
    $this->travelTo('2026-12-08 21:00:00');
    $dish = Dish::factory()->create();
    $this->actingAs(staff(SystemRole::Owner));

    $this->post(route('stop-list.store'), [
        'type' => 'dish', 'id' => $dish->id, 'mode' => 'until_time', 'until' => '2026-12-08 20:30',
    ])->assertSessionHasErrors(['until' => 'Это время уже прошло — выберите время позже текущего']);

    expect(StopListEntry::query()->count())->toBe(0);
});

it('меняет срок уже стоящего на стопе блюда, а не добавляет второй стоп', function () {
    $this->travelTo('2026-12-08 12:00:00');
    $dish = Dish::factory()->create();
    $cook = staff(SystemRole::Cook);
    $this->actingAs(staff(SystemRole::Owner))
        ->post(route('stop-list.store'), ['type' => 'dish', 'id' => $dish->id, 'mode' => 'end_of_day']);
    $this->travelTo('2026-12-08 13:15:00');

    $this->actingAs($cook)
        ->post(route('stop-list.store'), ['type' => 'dish', 'id' => $dish->id, 'mode' => 'manual'])
        ->assertSessionHasNoErrors();

    $entry = StopListEntry::query()->sole();
    expect($entry->mode)->toBe(StopMode::Manual)
        ->and($entry->until)->toBeNull();

    $this->get(route('stop-list.index'))->assertInertia(fn ($page) => $page
        ->where('entries.0.author', $cook->name)
        ->where('entries.0.changed_at', '2026-12-08T13:15:00+05:00'));
});
