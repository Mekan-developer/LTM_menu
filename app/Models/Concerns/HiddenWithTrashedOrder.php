<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Позиции, оплаты, доставка и вызовы заказа из корзины не видны нигде: ни на кухне,
 * ни у курьера, ни в кассе, ни по прямой ссылке. Корзина читает их, снимая этот scope.
 *
 * Модель должна иметь связь order(), а Order — SoftDeletes.
 */
trait HiddenWithTrashedOrder
{
    public const TRASHED_ORDER_SCOPE = 'orderNotTrashed';

    public static function bootHiddenWithTrashedOrder(): void
    {
        static::addGlobalScope(self::TRASHED_ORDER_SCOPE, fn (Builder $query) => $query->whereHas('order'));
    }
}
