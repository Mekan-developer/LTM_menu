<?php

namespace App\Models;

use Database\Factories\DishPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Фото блюда. path пуст, пока снимок конвертируется в очереди. */
class DishPhoto extends Model
{
    /** @use HasFactory<DishPhotoFactory> */
    use HasFactory;

    protected $fillable = ['dish_id', 'path', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /** @return BelongsTo<Dish, $this> */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }

    public function url(): ?string
    {
        return $this->path ? Storage::disk('public')->url($this->path) : null;
    }
}
