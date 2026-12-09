<?php

namespace App\Support;

use App\Models\Dish;
use App\Models\DishIngredient;

/**
 * Себестоимость порции, наценка и доля себестоимости в цене (ТЗ 2.3).
 * Считается на лету по текущим ценам продуктов — при смене цены продукта пересчитываются все блюда с ним.
 * Пока идёт акция, то же самое считается и от акционной цены: реальная наценка ниже и может уйти в минус.
 * Нужны загруженные ingredients.product.
 *
 * @phpstan-type Result array{cost: int, markup: ?float, share: ?float, has_recipe: bool, sale_price: ?int, sale_markup: ?float, sale_share: ?float}
 */
final class Costing
{
    /** @return Result */
    public static function of(Dish $dish): array
    {
        $cost = (int) $dish->ingredients->sum(fn (DishIngredient $i) => $i->cost());
        $salePrice = $dish->onSale() ? (int) $dish->sale_price : null;

        return [
            'cost' => $cost,
            'markup' => self::markup($dish->price, $cost),
            'share' => self::share($dish->price, $cost),
            'has_recipe' => $dish->ingredients->isNotEmpty(),
            'sale_price' => $salePrice,
            'sale_markup' => $salePrice === null ? null : self::markup($salePrice, $cost),
            'sale_share' => $salePrice === null ? null : self::share($salePrice, $cost),
        ];
    }

    /** Наценка: на сколько % цена выше себестоимости. */
    private static function markup(int $price, int $cost): ?float
    {
        return $cost > 0 ? round(($price - $cost) / $cost * 100, 1) : null;
    }

    /** Доля себестоимости в цене. */
    private static function share(int $price, int $cost): ?float
    {
        return $price > 0 ? round($cost / $price * 100, 1) : null;
    }
}
