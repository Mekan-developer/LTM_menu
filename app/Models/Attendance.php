<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Отметка прихода и ухода (на общем планшете по PIN). Исправить может пользователь с правом «Смены», с причиной. */
class Attendance extends Model
{
    protected $fillable = ['branch_id', 'user_id', 'shift_id', 'clock_in', 'clock_out', 'corrected_by', 'correction_reason'];

    protected function casts(): array
    {
        return ['clock_in' => 'datetime', 'clock_out' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** Ухода нет дольше, чем мог длиться рабочий день: часов после конца смены. */
    public const FORGOTTEN_AFTER_SHIFT_HOURS = 4;

    /** То же для прихода вне графика: часов после прихода. */
    public const FORGOTTEN_UNPLANNED_HOURS = 16;

    /**
     * Сотрудник забыл отметить уход. Такая отметка не держит его «на смене», не мешает отметить
     * новый приход и не накручивает часы в табеле — её исправляет администратор.
     * Смену нужно загрузить заранее (with('shift')).
     */
    public function isForgotten(): bool
    {
        if ($this->clock_out !== null) {
            return false;
        }

        $deadline = $this->shift_id !== null && $this->shift !== null
            ? $this->shift->ends_at->copy()->addHours(self::FORGOTTEN_AFTER_SHIFT_HOURS)
            : $this->clock_in->copy()->addHours(self::FORGOTTEN_UNPLANNED_HOURS);

        return now()->greaterThan($deadline);
    }

    /** Отработано минут; открытая отметка — до текущего момента, забытая — 0, пока её не исправят. */
    public function minutes(): int
    {
        if ($this->isForgotten()) {
            return 0;
        }

        return (int) $this->clock_in->diffInMinutes($this->clock_out ?? now());
    }
}
