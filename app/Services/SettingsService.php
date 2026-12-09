<?php

namespace App\Services;

use App\Repositories\SettingRepository;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SettingsService
{
    private const CACHE_KEY = 'crm.settings';

    /** @var array<string, mixed>|null */
    private ?array $resolved = null;

    public function __construct(
        private readonly SettingRepository $settings,
        private readonly ActionLogger $logger,
    ) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $defaults = config('restaurant.defaults');

        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, fn () => $this->settings->all());
        } catch (Throwable) {
            $stored = []; // до первой миграции таблицы ещё нет
        }

        return $this->resolved = array_merge($defaults, array_intersect_key($stored, $defaults));
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Сохраняет изменённые значения и пишет в журнал, что было и что стало:
     * лимит скидки, подтверждение QR-заказов и выход с планшета влияют на деньги и безопасность.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): void
    {
        $defaults = config('restaurant.defaults');
        $current = $this->all();
        $changes = [];

        foreach (array_intersect_key($values, $defaults) as $key => $value) {
            $value = $this->cast($value, $defaults[$key]);
            $old = $this->cast($current[$key] ?? null, $defaults[$key]);

            if ($value === $old) {
                continue;
            }

            $this->settings->put($key, $value);
            $changes[$key] = [$old, $value];
        }

        if ($changes === []) {
            return;
        }

        Cache::forget(self::CACHE_KEY);
        $this->resolved = null;
        $this->logger->log(ActionLogger::SETTINGS_CHANGED, payload: ['changes' => $changes]);
    }

    /** Значение того же типа, что и умолчание: «10» из формы — число, очищенное поле — пустая строка. */
    private function cast(mixed $value, mixed $default): mixed
    {
        return match (true) {
            is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            is_int($default) => (int) $value,
            default => (string) ($value ?? ''),
        };
    }
}
