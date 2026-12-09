<?php

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\SystemRole;
use App\Models\DiningTable;
use App\Models\Order;
use Illuminate\Support\Str;

function openTableOrder(int $hoursAgo): Order
{
    return Order::create([
        'public_token' => Str::random(32),
        'dining_table_id' => DiningTable::factory()->create()->id,
        'source' => OrderSource::Waiter->value,
        'status' => OrderStatus::Open->value,
        'opened_at' => now()->subHours($hoursAgo),
    ]);
}

it('дашборд отдельно считает столы с заказами, забытыми открытыми больше 12 часов', function () {
    openTableOrder(1);
    $forgotten = openTableOrder(30);
    openTableOrder(13);
    openTableOrder(40)->delete();

    $this->actingAs(staff(SystemRole::Owner))->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('today.open_tables', 3)
            ->where('today.stale_tables.count', 2)
            ->where('today.stale_tables.since', $forgotten->opened_at->toDateString()));
});
