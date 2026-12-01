<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;

class StaffNotificationRepository
{
    /** @return Collection<int, User> */
    public function activeStaff(): Collection
    {
        return User::query()->where('is_active', true)->get();
    }

    /**
     * Сколько непрочитанных каждого типа.
     *
     * @param  list<string>  $types
     * @return array<string, int>
     */
    public function unreadByType(User $user, array $types): array
    {
        return $user->notifications()->whereNull('read_at')->whereIn('type', $types)
            ->reorder()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->toBase()
            ->pluck('total', 'type')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * @param  list<string>  $types
     * @return Collection<int, DatabaseNotification>
     */
    public function latest(User $user, array $types, int $limit = 20): Collection
    {
        return $user->notifications()->whereIn('type', $types)->limit($limit)->get();
    }

    /** @param list<string>|null $types null — любые */
    public function markRead(User $user, ?array $types = null, ?string $id = null): void
    {
        $user->notifications()->whereNull('read_at')
            ->when($types !== null, fn ($q) => $q->whereIn('type', $types))
            ->when($id !== null, fn ($q) => $q->whereKey($id))
            ->update(['read_at' => now()]);
    }

    public function deleteOlderThan(int $days): int
    {
        return DatabaseNotification::query()->where('created_at', '<', now()->subDays($days))->delete();
    }
}
