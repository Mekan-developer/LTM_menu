<?php

namespace App\Support;

use GdImage;
use RuntimeException;

/**
 * Два WebP из одного снимка блюда: большое фото (длинная сторона ≤ restaurant.photo.max_side)
 * и квадратное превью restaurant.photo.thumb_side для списков, обрезанное по центру.
 */
class DishPhotoImage
{
    private function __construct(private readonly GdImage $image) {}

    /** Снимок из байтов файла; null — это не картинка. */
    public static function fromString(string $bytes): ?self
    {
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image); // палитровый PNG в WebP не кодируется
        imagesavealpha($image, true);

        return new self($image);
    }

    public function large(): string
    {
        $width = imagesx($this->image);
        $height = imagesy($this->image);
        $scale = min(1, (int) config('restaurant.photo.max_side') / max($width, $height));

        if ($scale >= 1) {
            return $this->encode($this->image);
        }

        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        return $this->encode($this->copy(0, 0, $width, $height, $targetWidth, $targetHeight));
    }

    /** Квадрат по центру снимка; маленький снимок не растягивается. */
    public function thumbnail(): string
    {
        $width = imagesx($this->image);
        $height = imagesy($this->image);
        $side = min($width, $height);
        $target = min($side, (int) config('restaurant.photo.thumb_side'));

        return $this->encode($this->copy(
            intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, $target, $target,
        ));
    }

    private function copy(int $x, int $y, int $width, int $height, int $targetWidth, int $targetHeight): GdImage
    {
        $copy = imagecreatetruecolor(max(1, $targetWidth), max(1, $targetHeight));
        // Прозрачность PNG и WebP сохраняется.
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $this->image, 0, 0, $x, $y, $targetWidth, $targetHeight, $width, $height);

        return $copy;
    }

    private function encode(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, (int) config('restaurant.photo.webp_quality'));
        $webp = ob_get_clean();

        if ($webp === false || $webp === '') {
            throw new RuntimeException('WebP encoding failed');
        }

        return $webp;
    }
}
