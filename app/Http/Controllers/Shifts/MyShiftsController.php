<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Shift;
use App\Services\ShiftService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «Мой график»: каждый сотрудник видит свои смены и отработанные часы (ТЗ 2.12). */
class MyShiftsController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $today = CarbonImmutable::now()->startOfDay();
        $monthStart = $today->startOfMonth();

        return Inertia::render('Shifts/Mine', [
            // Ближайшие — те, что ещё не закончились; сегодняшняя уже отработанная смена уходит в «прошедшие».
            'upcoming' => $this->shifts->shiftsBetween($today, $today->addDays(31), $user->id)
                ->filter(fn (Shift $s) => $s->ends_at->isFuture())
                ->map(fn (Shift $s) => [
                    'id' => $s->id,
                    'starts_at' => $s->starts_at->toIso8601String(),
                    'ends_at' => $s->ends_at->toIso8601String(),
                    'note' => $s->note,
                ])->values(),
            // Что получилось со сменами месяца: опоздания и пропуски видны по дням, а не одной цифрой.
            'past' => $this->shifts->shiftsBetween($monthStart, now(), $user->id)
                ->reverse()
                ->map(fn (Shift $s) => [
                    'id' => $s->id,
                    'starts_at' => $s->starts_at->toIso8601String(),
                    'ends_at' => $s->ends_at->toIso8601String(),
                    'minutes' => $s->attendance?->minutes(),
                    'forgotten' => (bool) $s->attendance?->isForgotten(),
                    'late' => $this->shifts->lateMinutes($s, $s->attendance),
                    'early' => $this->shifts->earlyMinutes($s, $s->attendance),
                    'missed' => $s->attendance === null && $s->ends_at->isPast(),
                    'ongoing' => $s->ends_at->isFuture(),
                ])->values(),
            'month' => $this->shifts->timesheet($monthStart, $monthStart->addMonth(), $user->id)->first(),
            'recent' => Attendance::query()->where('user_id', $user->id)->with('shift')->latest('clock_in')->limit(10)->get()
                ->map(fn (Attendance $a) => ShiftController::attendanceRow($a))->values(),
            'onShift' => $this->shifts->openAttendance($user) !== null,
        ]);
    }
}
