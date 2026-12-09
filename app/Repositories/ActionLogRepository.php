<?php

namespace App\Repositories;

use App\Models\ActionLog;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Hall;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ActionLogRepository
{
    /** @param array<string, mixed> $data */
    public function create(array $data): ActionLog
    {
        return ActionLog::create($data);
    }

    /**
     * @param  array{action: ?string, user: ?int, from: ?string, to: ?string}  $filters
     * @return CursorPaginator<int, ActionLog>
     */
    public function paginate(array $filters, int $perPage = 50): CursorPaginator
    {
        return ActionLog::query()
            ->with('user:id,name')
            ->when($filters['action'], fn ($q, string $action) => $q->where('action', $action))
            ->when($filters['user'], fn ($q, int $user) => $q->where('user_id', $user))
            ->when($filters['from'], fn ($q, string $from) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn ($q, string $to) => $q->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
            ->orderByDesc('id')
            ->cursorPaginate($perPage)
            ->withQueryString();
    }

    /**
     * Названия блюд, категорий, залов и сотрудников, упомянутых в записях, — одним запросом на тип.
     * Удалённое остаётся без названия: журнал покажет номер.
     *
     * @param  array<string, list<int>>  $ids  тип → id
     * @return array<string, string> «тип:id» → название
     */
    public function names(array $ids): array
    {
        $names = [];
        $add = function (string $type, iterable $rows, callable $label) use (&$names): void {
            foreach ($rows as $row) {
                $names["$type:{$row->getKey()}"] = $label($row);
            }
        };
        $keys = fn (string $type) => array_values(array_unique($ids[$type] ?? []));

        if ($keys('dish') !== []) {
            $add('dish', Dish::query()->whereKey($keys('dish'))->get(), fn (Dish $d) => $d->localizedName());
        }
        if ($keys('category') !== []) {
            $add('category', Category::query()->whereKey($keys('category'))->get(), fn (Category $c) => $c->localizedName());
        }
        if ($keys('hall') !== []) {
            $add('hall', Hall::withTrashed()->whereKey($keys('hall'))->get(), fn (Hall $h) => $h->localizedName());
        }
        if ($keys('user') !== []) {
            $add('user', User::query()->whereKey($keys('user'))->get(['id', 'name']), fn (User $u) => $u->name);
        }

        return $names;
    }

    /** @return Collection<int, array{id: int, name: string}> */
    public function authors(): Collection
    {
        return User::query()
            ->whereIn('id', ActionLog::query()->whereNotNull('user_id')->select('user_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]);
    }
}
