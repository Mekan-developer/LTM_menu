<?php

namespace App\Jobs;

use App\Models\DishPhoto;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Сжимает фото блюда в WebP (длинная сторона ≤ 1200 px), чтобы меню грузилось быстро. */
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

        $image = imagecreatefromstring($local->get($this->tmpPath));

        if ($image === false) {
            $this->discard();

            throw new RuntimeException("Не удалось прочитать фото #{$this->photoId} блюда #{$photo->dish_id}");
        }

        imagepalettetotruecolor($image); // палитровый PNG в WebP не кодируется
        imagesavealpha($image, true);
        $image = $this->resize($image, (int) config('restaurant.photo.max_side'));

        ob_start();
        imagewebp($image, null, (int) config('restaurant.photo.webp_quality'));
        $webp = ob_get_clean();
        imagedestroy($image);

        if ($webp === false || $webp === '') {
            throw new RuntimeException("WebP encoding failed for dish photo {$photo->id}");
        }

        $path = "dishes/{$photo->dish_id}-{$photo->id}-".now()->timestamp.'.webp';
        Storage::disk('public')->put($path, $webp);

        // Пока шла конвертация, фото могли удалить — тогда файл не оставляем.
        if (DishPhoto::query()->whereKey($photo->id)->update(['path' => $path]) === 0) {
            Storage::disk('public')->delete($path);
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

    private function resize(\GdImage $image, int $maxSide): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $maxSide / max($w, $h));

        if ($scale >= 1) {
            return $image;
        }

        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $resized = imagecreatetruecolor($nw, $nh);
        // Прозрачность PNG и WebP сохраняется.
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($image);

        return $resized;
    }
}
