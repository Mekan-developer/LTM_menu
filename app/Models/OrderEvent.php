<?php

namespace App\Models;

use App\Enums\OrderEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Строка истории заказа: кто, когда и что изменил. Только запись, без обновлений. */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'user_id', 'by_guest', 'type', 'payload'];

    protected function casts(): array
    {
        return [
            'type' => OrderEventType::class,
            'by_guest' => 'boolean',
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
