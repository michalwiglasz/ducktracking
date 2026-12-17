<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DateTimeImmutable;
use DuckTracking\Model\Shipment\Shipment;

final readonly class ShipmentTrackingSummary
{
	public function __construct(
		public Shipment $shipment,
		public ?DateTimeImmutable $lastAttemptAt,
		public ?DateTimeImmutable $nextCheckAt,
		public ?string $lastError,
	) {}


	public function canCheck(): bool
	{
		return !$this->shipment->status->isClosed() && $this->shipment->trackingNumber !== null;
	}
}
