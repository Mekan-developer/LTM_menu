<?php

namespace App\Models;

use Database\Factories\DishPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Фото блюда: большое (path) и превью 400×400 (thumb_path).
 * path пуст, пока снимок конвертируется в очереди.
 */
class DishPhoto extends Model
{
    /** @use HasFactory<DishPhotoFactory> */
    use HasFactory;

    protected $fillable = ['dish_id', 'path', 'thumb_path', 'sort'];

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

    /** Превью; у старых фото, пока превью не сделано, — большое фото. */
    public function thumbUrl(): ?string
    {
        return $this->thumb_path ? Storage::disk('public')->url($this->thumb_path) : $this->url();
    }

    /** Удалить файлы фото с диска; саму запись удаляет вызывающий. */
    public function deleteFiles(): void
    {
        $files = array_values(array_filter([$this->path, $this->thumb_path]));

        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }
    }
}
