<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final readonly class NotificationPreference
{
	public function __construct(
		public int $owner,
		public bool $newShipment,
		public bool $readyForPickup,
	) {
	}
}
