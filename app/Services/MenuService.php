<?php

namespace App\Services;

use App\Jobs\ConvertDishPhotoToWebp;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishPhoto;
use App\Repositories\MenuRepository;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MenuService
{
    public function __construct(
        private readonly MenuRepository $menu,
        private readonly ActionLogger $logger,
    ) {}

    /** @param array<string, mixed> $data */
    public function createCategory(array $data): Category
    {
        return $this->menu->createCategory($data + ['sort' => $this->menu->nextCategorySort()]);
    }

    /** @param array<string, mixed> $data */
    public function updateCategory(Category $category, array $data): Category
    {
        return $this->menu->updateCategory($category, $data);
    }

    public function deleteCategory(Category $category): void
    {
        DB::transaction(function () use ($category) {
            $category->load('dishes.photos');
            $category->dishes->each(fn (Dish $d) => $d->photos->each(fn (DishPhoto $p) => $this->deleteFile($p->path)));
            $category->stopEntry()->delete();
            $category->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $photos
     * @param  list<string>  $photoOrder
     */
    public function createDish(array $data, array $photos = [], array $photoOrder = []): Dish
    {
        $data = $this->normalizePrices($data);
        $data['sort'] = $this->menu->nextDishSort((int) $data['category_id']);

        $dish = $this->menu->createDish($data);
        $this->syncPhotos($dish, $photos, [], $photoOrder);

        return $dish;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $photos  новые фото
     * @param  list<int>  $removedPhotoIds
     * @param  list<string>  $photoOrder
     */
    public function updateDish(Dish $dish, array $data, array $photos = [], array $removedPhotoIds = [], array $photoOrder = []): Dish
    {
        $oldPrice = $dish->price;
        $oldSale = $this->saleSnapshot($dish);
        $data = $this->normalizePrices($data);

        $this->menu->updateDish($dish, $data);

        if ($oldPrice !== $dish->price) {
            $this->logger->log(ActionLogger::PRICE_CHANGED, $dish, ['old' => $oldPrice, 'new' => $dish->price, 'name' => $dish->name_ru]);
        }

        if ($oldSale !== $this->saleSnapshot($dish)) {
            $this->logger->log(ActionLogger::SALE_CHANGED, $dish, ['old' => $oldSale, 'new' => $this->saleSnapshot($dish), 'name' => $dish->name_ru]);
        }

        $this->syncPhotos($dish, $photos, $removedPhotoIds, $photoOrder);

        return $dish;
    }

    public function deleteDish(Dish $dish): void
    {
        $dish->photos()->get()->each(fn (DishPhoto $p) => $this->deleteFile($p->path));
        $dish->stopEntry()->delete();
        $dish->delete();
    }

    /**
     * Убрать отмеченные фото, добавить новые и расставить по порядку. Новые конвертируются
     * в WebP в очереди: исходники кладём во временную папку.
     *
     * @param  array<int, UploadedFile>  $photos
     * @param  list<int>  $removedIds  чужие id не трогаются
     * @param  list<string>  $order  «id» или «new:номер»; не названные остаются в конце
     */
    private function syncPhotos(Dish $dish, array $photos, array $removedIds, array $order): void
    {
        $dish->photos()->whereKey($removedIds)->get()->each(function (DishPhoto $photo) {
            $this->deleteFile($photo->path);
            $photo->delete();
        });

        $byToken = $dish->photos()->get()->keyBy(fn (DishPhoto $p) => (string) $p->id)->all();
        $queued = [];

        foreach ($photos as $index => $file) {
            $tmp = $file->store('dishes/tmp', 'local');

            if ($tmp === false) {
                throw new \RuntimeException('Could not store the uploaded dish photo');
            }

            $photo = $dish->photos()->create(['sort' => count($byToken)]);
            $byToken["new:{$index}"] = $photo;
            $queued[] = [$photo->id, $tmp];
        }

        collect($order)->map(fn (string $token) => $byToken[$token] ?? null)->filter()
            ->concat(array_values($byToken))
            ->unique('id')->values()
            ->each(fn (DishPhoto $photo, int $sort) => $photo->update(['sort' => $sort]));

        foreach ($queued as [$id, $tmp]) {
            ConvertDishPhotoToWebp::dispatch($id, $tmp);
        }
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Цены из формы (TMT) — в тенге. Без акционной цены период не храним.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePrices(array $data): array
    {
        $data['price'] = Money::toMinor($data['price']);

        if (array_key_exists('sale_price', $data)) {
            $hasSale = filled($data['sale_price']);
            $data['sale_price'] = $hasSale ? Money::toMinor($data['sale_price']) : null;
            $data['sale_from'] = $hasSale ? ($data['sale_from'] ?? null) : null;
            $data['sale_until'] = $hasSale ? ($data['sale_until'] ?? null) : null;
        }

        return $data;
    }

    /** @return array{price: ?int, from: ?string, until: ?string} */
    private function saleSnapshot(Dish $dish): array
    {
        return [
            'price' => $dish->sale_price,
            'from' => $dish->sale_from?->toDateString(),
            'until' => $dish->sale_until?->toDateString(),
        ];
    }
}
