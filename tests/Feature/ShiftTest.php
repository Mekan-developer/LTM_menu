<?php

use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\Attendance;
use App\Models\Delivery;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Shift;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\ShiftService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 08:55'); // понедельник
    $this->admin = staff(SystemRole::HallAdmin);
    $this->actingAs($this->admin);
});

it('добавляет смену; ночная смена заканчивается на следующий день; пересечения нельзя', function () {
    $waiter = staff(SystemRole::Waiter);

    $this->post(route('shifts.store'), ['user_id' => $waiter->id, 'date' => '2026-12-07', 'start' => '18:00', 'end' => '02:00'])
        ->assertSessionHasNoErrors();
    $shift = Shift::sole();
    expect($shift->ends_at->toDateTimeString())->toBe('2026-12-08 02:00:00')
        ->and($shift->branch_id)->not->toBeNull();

    $this->post(route('shifts.store'), ['user_id' => $waiter->id, 'date' => '2026-12-07', 'start' => '20:00', 'end' => '23:00'])
        ->assertSessionHasErrors('start');
});

it('шаблон 2/2 заполняет период, занятые дни не трогает', function () {
    $cook = staff(SystemRole::Cook);
    $this->post(route('shifts.store'), ['user_id' => $cook->id, 'date' => '2026-12-07', 'start' => '10:00', 'end' => '16:00']);

    $this->post(route('shifts.pattern'), [
        'user_id' => $cook->id, 'rule' => 'cycle', 'from' => '2026-12-07', 'until' => '2026-12-14', 'work' => 2, 'off' => 2, 'start' => '09:00', 'end' => '21:00',
    ])->assertSessionHasNoErrors();

    // 7,8 — работа (7-е уже было), 9,10 — выходные, 11,12 — работа, 13,14 — выходные
    expect(Shift::where('user_id', $cook->id)->orderBy('starts_at')->get()->map(fn ($s) => $s->starts_at->format('d H:i'))->all())
        ->toBe(['07 10:00', '08 09:00', '11 09:00', '12 09:00']);
});

/** Заполнить график на период; по умолчанию — вся первая неделя декабря с 09:00 до 18:00. */
function fillShifts(User $user, array $data): TestResponse
{
    return test()->post(route('shifts.pattern'), [
        'user_id' => $user->id, 'rule' => 'all', 'from' => '2026-12-07', 'until' => '2026-12-13',
        'start' => '09:00', 'end' => '18:00', ...$data,
    ]);
}

it('заполняет период по выбранному правилу', function (array $data, array $expectedDays) {
    $cook = staff(SystemRole::Cook);

    fillShifts($cook, $data)->assertSessionHasNoErrors();

    expect(Shift::where('user_id', $cook->id)->orderBy('starts_at')->get()->map(fn ($s) => $s->starts_at->format('m-d'))->all())
        ->toBe($expectedDays);
})->with([
    'все дни' => [['rule' => 'all', 'until' => '2026-12-09'], ['12-07', '12-08', '12-09']],
    'нечётные числа через границу месяца' => [
        ['rule' => 'odd', 'from' => '2026-12-29', 'until' => '2027-01-03'], ['12-29', '12-31', '01-01', '01-03'],
    ],
    'чётные числа' => [['rule' => 'even'], ['12-08', '12-10', '12-12']],
    'дни недели: пн и сб' => [['rule' => 'weekdays', 'weekdays' => [1, 6]], ['12-07', '12-12']],
]);

it('заполняет все три месяца с комментарием на каждой смене', function () {
    $cook = staff(SystemRole::Cook);

    fillShifts($cook, ['until' => '2027-03-06', 'note' => 'бар'])->assertSessionHasNoErrors();

    expect(Shift::count())->toBe(90)
        ->and(Shift::where('note', 'бар')->count())->toBe(90);
});

it('не заполняет период длиннее трёх месяцев', function () {
    fillShifts(staff(SystemRole::Cook), ['until' => '2027-03-07'])->assertSessionHasErrors('until');

    expect(Shift::count())->toBe(0);
});

it('требует выбрать дни недели', function () {
    fillShifts(staff(SystemRole::Cook), ['rule' => 'weekdays', 'weekdays' => []])->assertSessionHasErrors('weekdays');
});

it('добавляет вторую часть дня, а занятое время пропускает и сообщает об этом', function () {
    $cook = staff(SystemRole::Cook);
    fillShifts($cook, ['until' => '2026-12-08', 'start' => '09:00', 'end' => '14:00']);

    fillShifts($cook, ['until' => '2026-12-08', 'start' => '17:00', 'end' => '22:00']);
    fillShifts($cook, ['until' => '2026-12-09', 'start' => '17:00', 'end' => '22:00'])
        ->assertSessionHas('success', __('crm.shifts.created', ['n' => 1]).'. '.__('crm.shifts.skipped', ['n' => 2]));

    expect(Shift::count())->toBe(5);
});

it('копирует прошлую неделю на текущую', function () {
    $waiter = staff(SystemRole::Waiter);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-01 09:00', 'ends_at' => '2026-12-01 18:00']);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-03 09:00', 'ends_at' => '2026-12-03 18:00']);

    $this->post(route('shifts.copy-week'), ['week' => '2026-12-07'])->assertSessionHasNoErrors();
    $this->post(route('shifts.copy-week'), ['week' => '2026-12-07']); // повтор — без дублей

    expect(Shift::where('starts_at', '>=', '2026-12-07')->pluck('starts_at')->map->format('Y-m-d')->all())
        ->toBe(['2026-12-08', '2026-12-10']);
});

it('отметка по PIN на планшете: приход с опозданием, потом уход; вход в систему не происходит', function () {
    auth()->logout();
    $waiter = staff(SystemRole::Waiter, ['pin' => Hash::make('1234')]);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-07 09:00', 'ends_at' => '2026-12-07 21:00']);

    Carbon::setTestNow('2026-12-07 09:12');
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '0000'])->assertSessionHasErrors('pin');
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234'])
        ->assertRedirect(route('pin'))->assertSessionHas('success', fn ($m) => str_contains($m, '12'));
    $this->assertGuest();

    Carbon::setTestNow('2026-12-07 20:30');
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234'])->assertSessionHasNoErrors();

    $a = Attendance::sole();
    expect($a->shift_id)->not->toBeNull()
        ->and($a->minutes())->toBe(678)
        ->and(app(ShiftService::class)->lateMinutes($a->shift, $a))->toBe(12)
        ->and(app(ShiftService::class)->earlyMinutes($a->shift, $a))->toBe(30);
});

it('исправление отметки — с причиной и в журнал; можно внести забытую', function () {
    $cook = staff(SystemRole::Cook);

    $this->post(route('shifts.attendance'), ['user_id' => $cook->id, 'clock_in' => '2026-12-06T09:00', 'clock_out' => '2026-12-06T18:00'])
        ->assertSessionHasErrors('reason');
    $this->post(route('shifts.attendance'), [
        'user_id' => $cook->id, 'clock_in' => '2026-12-06T09:00', 'clock_out' => '2026-12-06T18:00', 'reason' => 'забыл отметиться',
    ])->assertSessionHasNoErrors();

    $a = Attendance::sole();
    $this->post(route('shifts.attendance', $a), [
        'user_id' => $cook->id, 'clock_in' => '2026-12-06T09:30', 'clock_out' => '2026-12-06T18:00', 'reason' => 'пришёл позже',
    ])->assertSessionHasNoErrors();

    expect($a->fresh()->clock_in->format('H:i'))->toBe('09:30')
        ->and($a->fresh()->corrected_by)->toBe($this->admin->id)
        ->and(ActionLog::where('action', 'attendance_corrected')->count())->toBe(2);
});

it('табель: план, факт, опоздания и пропуски', function () {
    $waiter = staff(SystemRole::Waiter);
    $s1 = Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-01 09:00', 'ends_at' => '2026-12-01 17:00']);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-02 09:00', 'ends_at' => '2026-12-02 17:00']); // пропуск
    Attendance::create(['branch_id' => 1, 'user_id' => $waiter->id, 'shift_id' => $s1->id, 'clock_in' => '2026-12-01 09:20', 'clock_out' => '2026-12-01 17:00']);

    $this->get(route('shifts.index', ['week' => '2026-12-01', 'from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertInertia(fn ($page) => $page->component('Shifts/Index')
            ->has('shifts', 2)
            ->where('shifts.0.late', 20)
            ->where('shifts.1.missed', true)
            ->where('timesheet.rows.0.planned_minutes', 960)
            ->where('timesheet.rows.0.worked_minutes', 460)
            ->where('timesheet.rows.0.late', 1)
            ->where('timesheet.rows.0.missed', 1));
});

it('с правилом «только после отметки» официант не открывает новый стол, курьер не получает заказ', function () {
    app(SettingsService::class)->update(['shift_clock_required' => true]);
    $waiter = staff(SystemRole::Waiter);
    $table = DiningTable::factory()->create();

    $this->actingAs($waiter)->post(route('waiter.open', $table))->assertSessionHasErrors('table');

    Attendance::create(['branch_id' => 1, 'user_id' => $waiter->id, 'clock_in' => now()]);
    $this->actingAs($waiter)->post(route('waiter.open', $table))->assertSessionHasNoErrors();

    $courier = staff(SystemRole::Courier);
    $dish = Dish::factory()->create();
    $this->actingAs($this->admin)->post(route('deliveries.store'), [
        'type' => 'delivery', 'name' => 'Merdan', 'phone' => '61234567', 'address' => 'Köşi 5', 'method' => 'cash',
        'items' => [['dish_id' => $dish->id, 'quantity' => 1]],
    ]);
    $this->post(route('deliveries.action', Delivery::sole()), ['action' => 'courier', 'courier_id' => $courier->id])
        ->assertSessionHasErrors('courier_id');
});

it('сотрудник видит свой график; без права «Смены» общий график закрыт', function () {
    $waiter = staff(SystemRole::Waiter);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-08 09:00', 'ends_at' => '2026-12-08 18:00']);

    $this->actingAs($waiter)->get(route('my-shifts'))
        ->assertInertia(fn ($page) => $page->component('Shifts/Mine')->has('upcoming', 1));
    $this->actingAs($waiter)->get(route('shifts.index'))->assertForbidden();
});

it('забытый уход: на следующий день PIN отмечает приход, а часы вчерашней смены не накручиваются', function () {
    auth()->logout();
    $waiter = staff(SystemRole::Waiter, ['pin' => Hash::make('1234')]);
    $monday = Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-07 09:00', 'ends_at' => '2026-12-07 21:00']);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-08 09:00', 'ends_at' => '2026-12-08 21:00']);

    Carbon::setTestNow('2026-12-07 08:58');
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234']);

    Carbon::setTestNow('2026-12-08 08:55'); // ухода вчера не было
    expect(app(ShiftService::class)->onShiftUserIds())->not->toContain($waiter->id);

    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234'])
        ->assertSessionHas('success', fn ($m) => str_contains($m, __('crm.shifts.clocked_in', ['name' => $waiter->name, 'time' => '08:55'])));

    $forgotten = Attendance::where('shift_id', $monday->id)->sole();
    expect($forgotten->clock_out)->toBeNull()
        ->and(Attendance::whereNull('clock_out')->count())->toBe(2);

    $this->actingAs($this->admin)
        ->get(route('shifts.index', ['week' => '2026-12-07', 'from' => '2026-12-07', 'to' => '2026-12-07']))
        ->assertInertia(fn ($page) => $page
            ->where('shifts.0.attendance.forgotten', true)
            ->where('timesheet.rows.0.worked_minutes', 0)
            ->where('timesheet.rows.0.forgotten', 1));
});

it('отметку нельзя внести на будущее время или поверх другой отметки того же сотрудника', function () {
    $cook = staff(SystemRole::Cook);
    $mark = fn (string $in, ?string $out) => $this->post(route('shifts.attendance'), [
        'user_id' => $cook->id, 'clock_in' => $in, 'clock_out' => $out, 'reason' => 'забыл отметиться',
    ]);

    $mark('2026-12-07T10:00', null)->assertSessionHasErrors('clock_in');
    $mark('2026-12-06T09:00', '2026-12-07T12:00')->assertSessionHasErrors('clock_out');

    $mark('2026-12-06T09:00', '2026-12-06T18:00')->assertSessionHasNoErrors();
    $mark('2026-12-06T17:00', '2026-12-06T22:00')->assertSessionHasErrors('clock_in');
    $mark('2026-12-06T18:00', '2026-12-06T22:00')->assertSessionHasNoErrors();

    expect(Attendance::count())->toBe(2);
});

it('прошлая неделя копируется без заблокированных сотрудников, и смену им поставить нельзя', function () {
    $fired = staff(SystemRole::Waiter, ['is_active' => false]);
    Shift::create(['branch_id' => 1, 'user_id' => $fired->id, 'starts_at' => '2026-12-01 09:00', 'ends_at' => '2026-12-01 18:00']);

    $this->post(route('shifts.copy-week'), ['week' => '2026-12-07'])->assertSessionHasNoErrors();
    $this->post(route('shifts.store'), ['user_id' => $fired->id, 'date' => '2026-12-08', 'start' => '09:00', 'end' => '18:00'])
        ->assertSessionHasErrors('user_id');

    expect(Shift::count())->toBe(1);
});

it('«Мой график»: ближайшие — только будущие, прошедшие показывают опоздание и пропуск, чужие смены не видны', function () {
    $waiter = staff(SystemRole::Waiter);
    $other = staff(SystemRole::Waiter);

    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-07 00:30', 'ends_at' => '2026-12-07 06:00']); // сегодня, прошла, без отметки
    $late = Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-02 09:00', 'ends_at' => '2026-12-02 18:00']);
    Attendance::create(['branch_id' => 1, 'user_id' => $waiter->id, 'shift_id' => $late->id, 'clock_in' => '2026-12-02 09:25', 'clock_out' => '2026-12-02 18:00']);
    Shift::create(['branch_id' => 1, 'user_id' => $waiter->id, 'starts_at' => '2026-12-07 18:00', 'ends_at' => '2026-12-07 23:00']); // сегодня вечером
    Shift::create(['branch_id' => 1, 'user_id' => $other->id, 'starts_at' => '2026-12-03 09:00', 'ends_at' => '2026-12-03 18:00']);
    Shift::create(['branch_id' => 1, 'user_id' => $other->id, 'starts_at' => '2026-12-09 09:00', 'ends_at' => '2026-12-09 18:00']);

    $this->actingAs($waiter)->get(route('my-shifts'))
        ->assertInertia(fn ($page) => $page
            ->has('upcoming', 1)
            ->where('upcoming.0.starts_at', fn ($v) => str_contains($v, '2026-12-07T18:00'))
            ->has('past', 2)
            ->where('past.0.missed', true) // самая свежая сверху
            ->where('past.1.late', 25)
            ->where('past.1.missed', false)
            ->where('month.missed', 1));
});

it('двойное нажатие на планшете — одна отметка: приход не превращается в мгновенный уход', function () {
    auth()->logout();
    $waiter = staff(SystemRole::Waiter, ['pin' => Hash::make('1234')]);

    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234']);
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234'])->assertSessionHasNoErrors();

    expect(Attendance::count())->toBe(1)
        ->and(Attendance::sole()->clock_out)->toBeNull();

    Carbon::setTestNow('2026-12-07 17:00');
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234']);
    $this->post(route('pin.clock'), ['user_id' => $waiter->id, 'pin' => '1234']);

    // Уход один, а второе нажатие не открыло новый приход.
    expect(Attendance::count())->toBe(1)
        ->and(Attendance::sole()->clock_out)->not->toBeNull();
});
