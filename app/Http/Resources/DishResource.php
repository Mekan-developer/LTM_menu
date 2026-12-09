<?php

namespace App\Http\Resources;

use App\Models\Dish;
use App\Models\DishPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Dish */
class DishResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name_tm' => $this->name_tm,
            'name_ru' => $this->name_ru,
            'description_tm' => $this->description_tm,
            'description_ru' => $this->description_ru,
            'weight' => $this->weight,
            'kind' => $this->kind->value,
            'price' => $this->price,
            'sale_price' => $this->sale_price,
            'sale_from' => $this->sale_from?->toDateString(),
            'sale_until' => $this->sale_until?->toDateString(),
            'on_sale' => $this->onSale(),
            'current_price' => $this->currentPrice(),
            'station' => $this->station->value,
            'photo_url' => $this->photoUrl(),
            'photo_thumb_url' => $this->photoThumbUrl(),
            // url = null — снимок ещё конвертируется.
            'photos' => $this->photos->map(fn (DishPhoto $p) => [
                'id' => $p->id, 'url' => $p->url(), 'thumb_url' => $p->url() === null ? null : $p->thumbUrl(),
            ])->values()->all(),
            'is_active' => $this->is_active,
            'stopped' => $this->relationLoaded('stopEntry') && $this->stopEntry !== null
                && ($this->stopEntry->mode->value === 'manual' || $this->stopEntry->until?->isFuture()),
        ];
    }
}
