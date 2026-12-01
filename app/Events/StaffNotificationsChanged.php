<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Появилось новое уведомление: колокольчик перечитывает свою ленту. Данных в событии нет. */
class StaffNotificationsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function broadcastOn(): array
    {
        return [new PrivateChannel('notifications')];
    }

    public function broadcastAs(): string
    {
        return 'notifications.changed';
    }
}
