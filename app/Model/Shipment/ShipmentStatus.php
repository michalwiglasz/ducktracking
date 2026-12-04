<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

enum ShipmentStatus: string
{
    case Registered = 'registered';
    case Preparing = 'preparing';
    case Shipped = 'shipped';
    case InTransit = 'in_transit';
    case ReadyForPickup = 'ready_for_pickup';
    case Delivered = 'delivered';

    public function showsDeliveryEstimate(): bool
    {
        return $this !== self::ReadyForPickup && $this !== self::Delivered;
    }

    public function acceptsNotice(self $next): bool
    {
        $phases = self::cases();
        return $this !== self::Delivered && array_search($next, $phases, true) >= array_search($this, $phases, true);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Registered => 'clipboard',
            self::Preparing => 'box-seam',
            self::Shipped => 'box-arrow-up-right',
            self::InTransit => 'truck',
            self::ReadyForPickup => 'geo-alt-fill',
            self::Delivered => 'check-circle-fill',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Evidováno',
            self::Preparing => 'Připravuje se',
            self::Shipped => 'Odesláno',
            self::InTransit => 'Na cestě',
            self::ReadyForPickup => 'K vyzvednutí',
            self::Delivered => 'Doručeno / vyzvednuto',
        };
    }
}
