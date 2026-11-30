<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/** В какие дни периода ставить смену при массовом заполнении графика. */
enum ShiftRepeat: string
{
    case All = 'all';           // каждый день
    case Odd = 'odd';           // нечётные числа месяца
    case Even = 'even';         // чётные числа месяца
    case Weekdays = 'weekdays'; // выбранные дни недели
    case Cycle = 'cycle';       // N дней работы / M выходных по кругу: 2/2, 5/2…

    /**
     * @param  int  $index  номер дня от начала периода, с нуля
     * @param  list<int>  $weekdays  дни недели по ISO: 1 — понедельник, 7 — воскресенье
     */
    public function includes(CarbonInterface $day, int $index, array $weekdays, int $work, int $off): bool
    {
        return match ($this) {
            self::All => true,
            self::Odd => $day->day % 2 === 1,
            self::Even => $day->day % 2 === 0,
            self::Weekdays => in_array($day->dayOfWeekIso, $weekdays, true),
            self::Cycle => $index % ($work + $off) < $work,
        };
    }
}
