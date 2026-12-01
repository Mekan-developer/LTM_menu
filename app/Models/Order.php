<?php

namespace App\Models;

use App\Enums\OrderChannel;
use App\Enums\OrderItemStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'public_token', 'dining_table_id', 'waiter_id', 'guest_id', 'source', 'channel', 'status', 'guest_comment',
        'discount_percent', 'subtotal', 'discount_amount', 'bonus_paid', 'delivery_fee', 'total', 'batch_counter',
        'opened_at', 'bill_requested_at', 'paid_at', 'closed_at', 'deleted_by', 'delete_reason', 'client_request_id',
    ];

    /** Совпадают с DEFAULT в миграции: после create() суммы и счётчик уже не null. */
    protected $attributes = [
        'discount_percent' => 0,
        'subtotal' => 0,
        'discount_amount' => 0,
        'bonus_paid' => 0,
        'delivery_fee' => 0,
        'total' => 0,
        'channel' => 'hall',
        'batch_counter' => 0,
    ];

    protected function casts(): array
    {
        return [
            'source' => OrderSource::class,
            'channel' => OrderChannel::class,
            'status' => OrderStatus::class,
            'discount_percent' => 'integer',
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'bonus_paid' => 'integer',
            'delivery_fee' => 'integer',
            'total' => 'integer',
            'batch_counter' => 'integer',
            'opened_at' => 'datetime',
            'bill_requested_at' => 'datetime',
            'paid_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** С удалёнными столами — номер стола нужен в истории заказов. */
    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Просьбы гостя, которые официант ещё не выполнил.
     *
     * @return HasMany<WaiterCall, $this>
     */
    public function openCalls(): HasMany
    {
        return $this->hasMany(WaiterCall::class)->whereNull('resolved_at')->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<Payment, $this> */
    public function activePayment(): HasOne
    {
        return $this->hasOne(Payment::class)->whereNull('cancelled_at')->latestOfMany();
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function hasUnsentItems(): bool
    {
        return $this->items()
            ->whereIn('status', [OrderItemStatus::Draft->value, OrderItemStatus::Pending->value])
            ->exists();
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** @return HasOne<Delivery, $this> */
    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    /** Заказ зала (не доставка и не самовывоз). */
    public function isHall(): bool
    {
        return $this->channel === OrderChannel::Hall;
    }

    /** @return BelongsTo<Guest, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }
}
