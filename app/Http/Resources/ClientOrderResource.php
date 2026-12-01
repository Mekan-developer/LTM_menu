<?php

namespace App\Http\Resources;

use App\Enums\DeliveryStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Заказ глазами клиента в приложении: без внутренних данных персонала.
 *
 * @mixin Order
 */
class ClientOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $delivery = $this->delivery;
        $cancelled = $delivery->status === DeliveryStatus::Cancelled;

        return [
            'token' => $this->public_token,
            'number' => $this->id,
            'type' => $this->channel->value,
            'status' => $delivery->status->value,
            'paid' => $this->status === OrderStatus::Paid,
            'can_cancel' => $delivery->status === DeliveryStatus::New,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount_amount,
            'delivery_fee' => $this->delivery_fee,
            'total' => $this->total,
            'payment_method' => $delivery->planned_method->value,
            'change_from' => $delivery->change_from,
            'name' => $delivery->customer_name,
            'phone' => $delivery->phone,
            'address' => $delivery->address,
            'entrance' => $delivery->entrance,
            'floor' => $delivery->floor,
            'apartment' => $delivery->apartment,
            'landmark' => $delivery->landmark,
            'latitude' => $delivery->latitude,
            'longitude' => $delivery->longitude,
            'comment' => $this->guest_comment,
            // У отменённого заказа позиции сняты все — клиент всё равно видит, что заказывал.
            'items' => $this->items
                ->filter(fn (OrderItem $i) => $cancelled || $i->status !== OrderItemStatus::Removed)
                ->map(fn (OrderItem $i) => [
                    'dish_id' => $i->dish_id,
                    'name_tm' => $i->name_tm,
                    'name_ru' => $i->name_ru,
                    'price' => $i->price,
                    'quantity' => $i->quantity,
                    'comment' => $i->comment,
                ])->values()->all(),
            // Курьера клиент видит, пока тот везёт заказ.
            'courier' => $delivery->status === DeliveryStatus::OnWay && $delivery->courier
                ? ['name' => $delivery->courier->name]
                : null,
            'cancel_reason' => $delivery->cancel_reason,
            'created_at' => $delivery->created_at?->toIso8601String(),
            'accepted_at' => $delivery->accepted_at?->toIso8601String(),
            'cooking_at' => $delivery->cooking_at?->toIso8601String(),
            'ready_at' => $delivery->ready_at?->toIso8601String(),
            'picked_at' => $delivery->picked_at?->toIso8601String(),
            'finished_at' => $delivery->finished_at?->toIso8601String(),
        ];
    }
}
