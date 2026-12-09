<?php

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderItem;

function openOrderWithSentItem($waiter): OrderItem
{
    $table = DiningTable::factory()->create();
    $dish = Dish::factory()->create(['price' => 9500]);

    test()->actingAs($waiter)->post(route('waiter.open', $table));
    $order = Order::sole();

    test()->post(route('waiter.items.store', $order), ['items' => [['dish_id' => $dish->id, 'quantity' => 2]]]);
    test()->post(route('waiter.send', $order));

    return OrderItem::sole();
}

it('официант открывает стол и отправляет блюда на кухню', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);

    expect($item->status)->toBe(OrderItemStatus::Sent)
        ->and($item->batch)->toBe(1)
        ->and($item->order->total)->toBe(19000);
});

it('официант без права не может удалить блюдо после кухни', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);

    $this->actingAs($waiter)
        ->delete(route('waiter.items.destroy', $item), ['reason' => 'гость передумал'])
        ->assertForbidden();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Sent);
});

it('администратор зала удаляет блюдо после кухни с причиной и это пишется в журнал', function () {
    $waiter = staff(SystemRole::Waiter);
    $admin = staff(SystemRole::HallAdmin);
    $item = openOrderWithSentItem($waiter);

    $this->actingAs($admin)
        ->delete(route('waiter.items.destroy', $item), ['reason' => 'гость передумал'])
        ->assertRedirect();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Removed)
        ->and($item->order->fresh()->total)->toBe(0)
        ->and(ActionLog::where('action', 'item_removed')->count())->toBe(1);
});

it('чужой официант не видит стол коллеги', function () {
    $item = openOrderWithSentItem(staff(SystemRole::Waiter));

    $this->actingAs(staff(SystemRole::Waiter))
        ->get(route('waiter.order', $item->order_id))
        ->assertForbidden();
});

it('кухня отмечает «Готово»', function () {
    $item = openOrderWithSentItem(staff(SystemRole::Waiter));

    $this->actingAs(staff(SystemRole::Cook))
        ->post(route('kitchen.ready', $item))
        ->assertRedirect();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Ready);
});

it('официант переносит заказ за свободный стол, и это пишется в журнал', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);
    $target = DiningTable::factory()->create(['number' => '7']);

    $this->actingAs($waiter)
        ->post(route('waiter.move', $item->order_id), ['table_id' => $target->id])
        ->assertSessionHasNoErrors();

    expect($item->order->fresh()->dining_table_id)->toBe($target->id)
        ->and(ActionLog::where('action', 'table_moved')->exists())->toBeTrue();
});

it('за занятый стол заказ перенести нельзя', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);
    $busy = DiningTable::factory()->create();
    $this->post(route('waiter.open', $busy));

    $this->post(route('waiter.move', $item->order_id), ['table_id' => $busy->id])
        ->assertSessionHasErrors('table_id');

    expect($item->order->fresh()->dining_table_id)->not->toBe($busy->id);
});

it('официант печатает счёт своего стола, чужой — нет', function () {
    $item = openOrderWithSentItem(staff(SystemRole::Waiter));

    $this->get(route('waiter.print', $item->order_id))->assertOk();

    $this->actingAs(staff(SystemRole::Waiter))
        ->get(route('waiter.print', $item->order_id))
        ->assertForbidden();
});

it('счёт не запрашивается, пока есть неотправленные позиции или счёт пуст', function () {
    $waiter = staff(SystemRole::Waiter);
    $this->actingAs($waiter)->post(route('waiter.open', DiningTable::factory()->create()));
    $order = Order::sole();

    $this->post(route('waiter.bill', $order))->assertSessionHasErrors('order');

    $this->post(route('waiter.items.store', $order), ['items' => [['dish_id' => Dish::factory()->create()->id, 'quantity' => 1]]]);
    $this->post(route('waiter.bill', $order))->assertSessionHasErrors('order');
    expect($order->fresh()->status)->toBe(OrderStatus::Open);

    $this->post(route('waiter.send', $order));
    $this->post(route('waiter.bill', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe(OrderStatus::BillRequested);
});

it('в оплаченном счёте нельзя убрать блюдо или передать стол', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);
    $item->order->forceFill(['status' => OrderStatus::Paid->value])->save();
    $admin = staff(SystemRole::HallAdmin);

    $this->actingAs($admin)
        ->delete(route('waiter.items.destroy', $item), ['reason' => 'гость передумал'])
        ->assertSessionHasErrors('order');
    $this->post(route('waiter.transfer', $item->order), ['waiter_id' => staff(SystemRole::Waiter)->id])
        ->assertSessionHasErrors('order');

    expect($item->fresh()->status)->toBe(OrderItemStatus::Sent)
        ->and($item->order->fresh())->total->toBe(19000)->waiter_id->toBe($waiter->id);
});

it('стол нельзя передать официанту, у которого он уже есть', function () {
    $waiter = staff(SystemRole::Waiter);
    $item = openOrderWithSentItem($waiter);

    $this->actingAs(staff(SystemRole::HallAdmin))
        ->post(route('waiter.transfer', $item->order), ['waiter_id' => $waiter->id])
        ->assertSessionHasErrors(['waiter_id' => __('crm.order.same_waiter')]);

    expect(ActionLog::where('action', 'table_transferred')->exists())->toBeFalse();
});
