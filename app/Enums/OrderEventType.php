<?php

namespace App\Enums;

/** Что произошло с заказом — строка истории (хронологии). */
enum OrderEventType: string
{
    case Opened = 'opened';
    case ItemsOrdered = 'items_ordered';     // гость заказал по QR
    case ItemsSent = 'items_sent';           // отправлены на кухню
    case QrConfirmed = 'qr_confirmed';
    case QrRejected = 'qr_rejected';
    case GuestChanged = 'guest_changed';
    case ItemRemoved = 'item_removed';
    case ItemReady = 'item_ready';
    case Served = 'served';
    case BillRequested = 'bill_requested';
    case WaiterCalled = 'waiter_called';
    case CallDone = 'call_done';
    case Transferred = 'transferred';
    case Moved = 'moved';
    case DeliveryStatus = 'delivery_status';
    case CourierAssigned = 'courier_assigned';
    case FeeChanged = 'fee_changed';
    case Cancelled = 'cancelled';
    case Paid = 'paid';
    case PaymentCancelled = 'payment_cancelled';
    case Reopened = 'reopened';
    case Deleted = 'deleted';
    case Restored = 'restored';
}
