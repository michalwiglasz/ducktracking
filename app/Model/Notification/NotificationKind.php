<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DuckTracking\Model\Shipment\Shipment;
use Nette\Utils\Strings;

enum NotificationKind: string
{
	case NewShipment = 'new_shipment';
	case ReadyForPickup = 'ready_for_pickup';

	private const DescriptionLengthLimit = 300;


	public function label(): string
	{
		return match ($this) {
			self::NewShipment => 'Nová zásilka',
			self::ReadyForPickup => 'Zásilka je k vyzvednutí',
		};
	}


	public function title(Shipment $shipment): string
	{
		$prefix = $this === self::ReadyForPickup ? 'K vyzvednutí' : $this->label();
		return $prefix . ': ' . Strings::truncate($shipment->getDescription(), self::DescriptionLengthLimit);
	}
}
