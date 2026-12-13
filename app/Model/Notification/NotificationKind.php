<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

enum NotificationKind: string
{
	case NewShipment = 'new_shipment';
	case ReadyForPickup = 'ready_for_pickup';


	public function title(?string $subtitle = null): string
	{
		$source = $subtitle === null ? '' : " od $subtitle";
		return match ($this) {
			self::NewShipment => "Nová zásilka$source",
			self::ReadyForPickup => "Zásilka$source je k vyzvednutí",
		};
	}
}
