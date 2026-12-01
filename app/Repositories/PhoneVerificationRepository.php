<?php

namespace App\Repositories;

use App\Models\PhoneVerificationCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class PhoneVerificationRepository
{
    public function latestFor(string $phone): ?PhoneVerificationCode
    {
        return PhoneVerificationCode::query()->where('phone', $phone)->latest('id')->first();
    }

    public function latestForLocked(string $phone): ?PhoneVerificationCode
    {
        return PhoneVerificationCode::query()->where('phone', $phone)->latest('id')->lockForUpdate()->first();
    }

    /**
     * Самая ранняя отправка за период, если их уже набралось $limit: после неё освободится место.
     * Без $column — по всей системе.
     */
    public function limitReachedSince(int $limit, CarbonInterface $since, ?string $column = null, ?string $value = null): ?CarbonInterface
    {
        $sent = PhoneVerificationCode::query()
            ->where('created_at', '>', $since)
            ->when($column !== null, fn ($q) => $q->where($column, $value))
            ->orderByDesc('created_at')
            ->skip(max(0, $limit - 1))
            ->first();

        return $sent?->created_at;
    }

    /**
     * Показать код сотруднику (SMS не ушла) или скрыть его (null).
     *
     * @return bool код стал виден именно сейчас
     */
    public function setUndelivered(int $id, ?string $code): bool
    {
        $record = PhoneVerificationCode::query()->find($id);

        if ($record === null) {
            return false;
        }

        $wasShown = $record->undelivered_code !== null;
        // Через модель, а не запросом: иначе код не зашифруется.
        $record->update(['undelivered_code' => $code]);

        return ! $wasShown && $code !== null;
    }

    /**
     * Неотправленные коды, которыми ещё можно войти: по номеру действует только последний.
     *
     * @return Collection<int, PhoneVerificationCode>
     */
    public function undeliveredActive(int $maxAttempts): Collection
    {
        return PhoneVerificationCode::query()
            ->whereIn('id', PhoneVerificationCode::query()->selectRaw('max(id)')->groupBy('phone'))
            ->whereNotNull('undelivered_code')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', $maxAttempts)
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): PhoneVerificationCode
    {
        return PhoneVerificationCode::query()->create($data);
    }
}
