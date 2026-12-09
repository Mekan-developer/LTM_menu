<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\MenuRepository;
use App\Support\MenuPresenter;
use Illuminate\Http\JsonResponse;

/** Меню для приложения: то же, что на странице /delivery, без стоп-листа. */
class MenuController extends Controller
{
    /** Картинка вместо фото у блюд без изображения (photo_url = null). Путь внутри public/. */
    private const DEFAULT_LOGO = 'assets/icons/logo.webp';

    public function __invoke(MenuRepository $menu, MenuPresenter $presenter): JsonResponse
    {
        $categories = $presenter->present($menu->activeMenu(), hideStopped: true);

        return response()->json([
            'menu' => array_map(fn (array $category) => [
                ...$category,
                'dishes' => array_map($this->withFullPhotoUrls(...), $category['dishes']),
            ], $categories),
            'version' => $presenter->version($categories),
            'logo' => asset(self::DEFAULT_LOGO),
        ]);
    }

    /**
     * Сайт отдаёт фото относительными ссылками («/storage/…»), приложению нужен полный адрес.
     *
     * @param  array<string, mixed>  $dish
     * @return array<string, mixed>
     */
    private function withFullPhotoUrls(array $dish): array
    {
        return [
            ...$dish,
            'photo_url' => $dish['photo_url'] === null ? null : asset($dish['photo_url']),
            'photos' => array_map(fn (string $url) => asset($url), $dish['photos']),
            'photo_thumb_url' => $dish['photo_thumb_url'] === null ? null : asset($dish['photo_thumb_url']),
            'photo_thumbs' => array_map(fn (string $url) => asset($url), $dish['photo_thumbs']),
        ];
    }
}
