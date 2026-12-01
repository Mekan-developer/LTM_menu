<?php

namespace App\Enums;

/** Что сделал клиент сам — из приложения или с гостевой страницы. Действия сотрудников сюда не попадают. */
enum GuestEventType: string
{
    case DeliveryOrdered = 'delivery_new';
    case DeliveryCancelled = 'delivery_cancelled';
    case BookingRequested = 'booking_new';
    case QrOrdered = 'qr_order';
    case WaiterCalled = 'waiter_call';
    case ReviewLeft = 'review';
    case GuestRegistered = 'guest_new';
    case SmsCodeWaiting = 'sms_code';

    /**
     * В каких разделах это новое; первый — куда ведёт уведомление.
     *
     * @return list<AdminSection>
     */
    public function sections(): array
    {
        return match ($this) {
            self::DeliveryOrdered, self::DeliveryCancelled => [AdminSection::Deliveries, AdminSection::Orders],
            self::BookingRequested => [AdminSection::Bookings],
            self::QrOrdered => [AdminSection::Waiter, AdminSection::Orders],
            self::WaiterCalled => [AdminSection::Waiter],
            self::ReviewLeft => [AdminSection::Reviews],
            self::GuestRegistered => [AdminSection::Guests],
            self::SmsCodeWaiting => [AdminSection::Settings],
        };
    }
}
