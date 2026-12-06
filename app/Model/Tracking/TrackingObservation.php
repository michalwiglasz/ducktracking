<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DateTimeImmutable;
use DuckTracking\Model\Shipment\ShipmentStatus;

final readonly class TrackingObservation
{
	public function __construct(
		public ShipmentStatus $status,
		public string $kind,
		public ?DateTimeImmutable $occurredAt = null,
		public ?DateTimeImmutable $pickupUntil = null,
		public ?string $place = null,
		public ?string $address = null,
		public ?DateTimeImmutable $estimate = null,
	) {}
}
