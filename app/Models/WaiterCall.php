<?php

namespace App\Models;

use App\Enums\WaiterCallType;
use App\Models\Concerns\HiddenWithTrashedOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaiterCall extends Model
{
    use HiddenWithTrashedOrder;

    protected $fillable = ['branch_id', 'order_id', 'type', 'comment', 'resolved_at', 'resolved_by'];

    protected function casts(): array
    {
        return [
            'type' => WaiterCallType::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
