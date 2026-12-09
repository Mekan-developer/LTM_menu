<?php

namespace App\Jobs;

use App\Models\DishPhoto;
use App\Support\DishPhotoImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Сжимает фото блюда в WebP, чтобы меню грузилось быстро: большое (длинная сторона ≤ 1200 px)
 * и квадратное превью 400×400 для списков.
 */
class ConvertDishPhotoToWebp implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $photoId, public string $tmpPath) {}

    public function handle(): void
    {
        $photo = DishPhoto::find($this->photoId);
        $local = Storage::disk('local');

        // Фото успели удалить, или исходника уже нет — пустая запись не нужна.
        if ($photo === null || ! $local->exists($this->tmpPath)) {
            $this->discard();

            return;
        }

        $image = DishPhotoImage::fromString((string) $local->get($this->tmpPath));

        if ($image === null) {
            $this->discard();

            throw new RuntimeException("Не удалось прочитать фото #{$this->photoId} блюда #{$photo->dish_id}");
        }

        $base = "dishes/{$photo->dish_id}-{$photo->id}-".now()->timestamp;
        $paths = ['path' => "{$base}.webp", 'thumb_path' => "{$base}-thumb.webp"];
        Storage::disk('public')->put($paths['path'], $image->large());
        Storage::disk('public')->put($paths['thumb_path'], $image->thumbnail());

        // Пока шла конвертация, фото могли удалить — тогда файлы не оставляем.
        if (DishPhoto::query()->whereKey($photo->id)->update($paths) === 0) {
            Storage::disk('public')->delete(array_values($paths));
        }

        $local->delete($this->tmpPath);
    }

    /** Все попытки неудачны: убрать пустую запись, чтобы она не занимала место из десяти. */
    public function failed(?Throwable $exception): void
    {
        $this->discard();
    }

    private function discard(): void
    {
        DishPhoto::query()->whereKey($this->photoId)->whereNull('path')->delete();
        Storage::disk('local')->delete($this->tmpPath);
    }
}
