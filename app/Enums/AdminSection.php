<?php

namespace App\Enums;

/** Разделы админки, у пунктов меню которых бывает счётчик новых событий. */
enum AdminSection: string
{
    case Deliveries = 'deliveries';
    case Orders = 'orders';
    case Bookings = 'bookings';
    case Waiter = 'waiter';
    case Reviews = 'reviews';
    case Guests = 'guests';
    case Settings = 'settings';

    /** Право, без которого раздел сотруднику не виден. */
    public function permission(): Permission
    {
        return match ($this) {
            self::Deliveries => Permission::Delivery,
            self::Orders => Permission::Orders,
            self::Bookings => Permission::Bookings,
            self::Waiter => Permission::AreaWaiter,
            self::Reviews => Permission::Reviews,
            self::Guests => Permission::Guests,
            self::Settings => Permission::Settings,
        };
    }
}
