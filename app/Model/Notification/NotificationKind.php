<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

enum NotificationKind: string
{
	case NewShipment = 'new_shipment';
	case ReadyForPickup = 'ready_for_pickup';


	public function title(): string
	{
		return match ($this) {
			self::NewShipment => 'Nová zásilka',
			self::ReadyForPickup => 'Zásilka je k vyzvednutí',
		};
	}
}
