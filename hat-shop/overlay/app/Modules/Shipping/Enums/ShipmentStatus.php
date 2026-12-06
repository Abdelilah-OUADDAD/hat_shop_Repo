<?php

namespace App\Modules\Shipping\Enums;

enum ShipmentStatus: string
{
    case PendingCreation = 'pending_creation';
    case CreationFailed = 'creation_failed';
    case Created = 'created';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingCreation => [self::Created, self::CreationFailed, self::Cancelled],
            self::CreationFailed => [self::PendingCreation, self::Cancelled],
            self::Created => [self::InTransit, self::OutForDelivery, self::Delivered, self::DeliveryFailed, self::Cancelled],
            self::InTransit => [self::OutForDelivery, self::Delivered, self::DeliveryFailed, self::Returned],
            self::OutForDelivery => [self::Delivered, self::DeliveryFailed],
            self::DeliveryFailed => [self::OutForDelivery, self::InTransit, self::Delivered, self::Returned],
            self::Delivered, self::Returned, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
