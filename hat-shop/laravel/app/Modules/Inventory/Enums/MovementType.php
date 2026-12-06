<?php

namespace App\Modules\Inventory\Enums;

enum MovementType: string
{
    case InitialStock = 'initial_stock';
    case Restock = 'restock';
    case ReservationCreated = 'reservation_created';
    case ReservationReleased = 'reservation_released';
    case ReservationConverted = 'reservation_converted';
    case CancellationRestock = 'cancellation_restock';
    case Return = 'return';
    case Adjustment = 'adjustment';
}
