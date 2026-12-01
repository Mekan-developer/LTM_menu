<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Models\Concerns\HiddenWithTrashedOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Доставка или самовывоз заказа (ТЗ 2.6). */
class Delivery extends Model
{
    use HiddenWithTrashedOrder;

    protected $fillable = [
        'order_id', 'status', 'customer_name', 'phone', 'address', 'planned_method', 'courier_id', 'created_by',
        'accepted_at', 'cooking_at', 'ready_at', 'picked_at', 'finished_at',
        'cancelled_at', 'cancelled_by', 'cancel_reason', 'cash_received_at', 'cash_received_by',
        'entrance', 'floor', 'apartment', 'landmark', 'latitude', 'longitude', 'change_from',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'planned_method' => PaymentMethod::class,
            'accepted_at' => 'datetime',
            'cooking_at' => 'datetime',
            'ready_at' => 'datetime',
            'picked_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cash_received_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'change_from' => 'integer',
        ];
    }

    /**
     * Подъезд, этаж, квартира, ориентир и точка на карте — для курьера и карточки заказа.
     *
     * @return array{entrance: ?string, floor: ?string, apartment: ?string, landmark: ?string, latitude: ?float, longitude: ?float}
     */
    public function addressDetails(): array
    {
        return [
            'entrance' => $this->entrance,
            'floor' => $this->floor,
            'apartment' => $this->apartment,
            'landmark' => $this->landmark,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
