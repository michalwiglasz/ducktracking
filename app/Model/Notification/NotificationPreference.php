<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final readonly class NotificationPreference
{
	/** @param list<string> $disabledCarriers */
	public function __construct(
		public int $owner,
		public bool $newShipment,
		public bool $readyForPickup,
		public array $disabledCarriers = [],
	) {
	}


	public function allowsCarrier(string $carrierCode): bool
	{
		return !in_array($carrierCode, $this->disabledCarriers, strict: true);
	}
}
