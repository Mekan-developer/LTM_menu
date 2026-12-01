<?php

namespace App\Services;

use App\Enums\AdminSection;
use App\Enums\GuestEventType;
use App\Events\StaffNotificationsChanged;
use App\Models\User;
use App\Notifications\GuestActivity;
use App\Repositories\StaffNotificationRepository;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Колокольчик и счётчики разделов: каждый сотрудник видит только то, на что у него есть права. */
class StaffNotificationService
{
    public function __construct(
        private readonly StaffNotificationRepository $notifications,
        private readonly Realtime $realtime,
    ) {}

    /**
     * Сообщить о действии клиента. Вызывается после сохранения: сбой уведомления
     * не должен отменять заказ, поэтому ошибка только пишется в лог.
     *
     * @param  array<string, mixed>  $data
     */
    public function notify(GuestEventType $type, array $data): void
    {
        try {
            $recipients = $this->notifications->activeStaff()
                ->filter(fn (User $user) => $this->visibleSections($user, $type) !== []);

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new GuestActivity($type, $data));
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $this->realtime->send(new StaffNotificationsChanged);
    }

    /**
     * @return array{
     *     unread: int,
     *     sections: array<string, int>,
     *     items: list<array{id: string, type: string, data: array<string, mixed>, sections: list<string>, read: bool, created_at: ?string}>
     * }
     */
    public function feed(User $user): array
    {
        $types = $this->visibleTypes($user);
        $unread = $this->notifications->unreadByType($user, $types);
        $sections = [];

        foreach ($unread as $type => $total) {
            foreach ($this->visibleSections($user, GuestEventType::from($type)) as $section) {
                $sections[$section] = ($sections[$section] ?? 0) + $total;
            }
        }

        return [
            'unread' => array_sum($unread),
            'sections' => $sections,
            'items' => array_values($this->notifications->latest($user, $types)->map(fn (DatabaseNotification $n) => [
                'id' => (string) $n->id,
                'type' => $n->type,
                'data' => $n->data,
                'sections' => $this->visibleSections($user, GuestEventType::from($n->type)),
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all()),
        ];
    }

    /** Прочитать одно уведомление, всё в разделе или всё сразу. Только свои. */
    public function markRead(User $user, ?string $id = null, ?AdminSection $section = null): void
    {
        $types = $section === null ? null : array_values(array_map(
            fn (GuestEventType $t) => $t->value,
            array_filter(GuestEventType::cases(), fn (GuestEventType $t) => in_array($section, $t->sections(), true)),
        ));

        $this->notifications->markRead($user, $types, $id);
    }

    public function prune(int $days = 30): int
    {
        return $this->notifications->deleteOlderThan($days);
    }

    /** @return list<string> */
    private function visibleSections(User $user, GuestEventType $type): array
    {
        return array_values(array_map(
            fn (AdminSection $s) => $s->value,
            array_filter($type->sections(), fn (AdminSection $s) => $user->hasPermission($s->permission())),
        ));
    }

    /** @return list<string> */
    private function visibleTypes(User $user): array
    {
        return array_values(array_map(
            fn (GuestEventType $t) => $t->value,
            array_filter(GuestEventType::cases(), fn (GuestEventType $t) => $this->visibleSections($user, $t) !== []),
        ));
    }
}
