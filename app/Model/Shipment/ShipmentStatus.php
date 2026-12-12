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
	case Cancelled = 'cancelled';

	public const ClosedValues = [self::Delivered->value, self::Cancelled->value];

	public function isClosed(): bool
	{
		return in_array($this->value, self::ClosedValues, true);
	}

	public function showsDeliveryEstimate(): bool
	{
		return $this !== self::ReadyForPickup && !$this->isClosed();
	}

	public function acceptsNotice(self $next): bool
	{
		$phases = self::cases();
		return !$this->isClosed() && array_search($next, $phases, true) >= array_search($this, $phases, true);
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
			self::Cancelled => 'Stornováno',
		};
	}
}
