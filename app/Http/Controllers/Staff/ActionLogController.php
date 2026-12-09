<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ActionLogRequest;
use App\Models\ActionLog;
use App\Repositories\ActionLogRepository;
use App\Services\ActionLogger;
use Inertia\Inertia;
use Inertia\Response;

/** Журнал действий (ТЗ 2.11) — право «Журнал действий». */
class ActionLogController extends Controller
{
    public function __construct(private readonly ActionLogRepository $logs) {}

    public function index(ActionLogRequest $request): Response
    {
        $filters = $request->filters();
        $page = $this->logs->paginate($filters);
        $items = collect($page->items());
        $names = $this->logs->names($this->mentioned($items->all()));
        $name = fn (?string $type, mixed $id) => $type !== null && $id !== null ? ($names["$type:$id"] ?? null) : null;

        return Inertia::render('Logs/Index', [
            'logs' => $items->map(function (ActionLog $log) use ($name) {
                $payload = $log->payload ?? [];

                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'user' => $log->user?->name,
                    // Заказ, к которому относится запись: из журнала можно открыть его карточку.
                    'order_id' => $log->subject_type === 'order' ? $log->subject_id : ($payload['order_id'] ?? null),
                    // Блюдо, категория, зал или курьер — по названию, а не по номеру.
                    'subject' => $log->action === ActionLogger::STOP_REMOVED
                        ? $name($payload['type'] ?? null, $payload['id'] ?? null)
                        : $name($log->subject_type, $log->subject_id),
                    'payload' => $log->action === ActionLogger::TABLE_TRANSFERRED
                        ? [...$payload, 'from' => $name('user', $payload['from'] ?? null), 'to' => $name('user', $payload['to'] ?? null)]
                        : $log->payload,
                    'created_at' => $log->created_at->toIso8601String(),
                ];
            }),
            'next' => $page->nextPageUrl(),
            'prev' => $page->previousPageUrl(),
            'filters' => $filters,
            'authors' => fn () => $this->logs->authors(),
            'canOrders' => $request->user()->hasPermission(Permission::Orders),
        ]);
    }

    /**
     * Кого и что упоминают записи страницы: тип → id.
     *
     * @param  array<int, ActionLog>  $logs
     * @return array<string, list<int>>
     */
    private function mentioned(array $logs): array
    {
        $ids = [];

        foreach ($logs as $log) {
            $payload = $log->payload ?? [];

            if ($log->subject_type !== null && $log->subject_id !== null) {
                $ids[$log->subject_type][] = (int) $log->subject_id;
            }

            if ($log->action === ActionLogger::STOP_REMOVED && isset($payload['type'], $payload['id'])) {
                $ids[$payload['type']][] = (int) $payload['id'];
            }

            if ($log->action === ActionLogger::TABLE_TRANSFERRED) {
                foreach (['from', 'to'] as $key) {
                    if (isset($payload[$key])) {
                        $ids['user'][] = (int) $payload[$key];
                    }
                }
            }
        }

        return $ids;
    }
}
