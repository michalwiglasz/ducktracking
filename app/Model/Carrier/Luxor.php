<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeImmutable;
use DuckTracking\Model\Shipment\Shipment;
use DuckTracking\Model\Shipment\ShipmentStatus;

final class Luxor extends Carrier
{
	public const SupportsPickupQrCode = true;
	public const PickupQrCodeNeedsPickupCode = false;
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('luxor', 'Luxor', ['www.luxor.cz', 'luxor.cz']);
	}

	protected function getPickupQrCodeContents(Shipment $shipment, ?string $pickupCode): ?string
	{
		return $shipment->orderReference;
	}

	public function pickupQrCodeAvailable(Shipment $shipment): bool
	{
		return $shipment->status === ShipmentStatus::ReadyForPickup
			&& $shipment->orderReference !== null && $shipment->orderReference !== ''
			&& !$shipment->hasMissedPickup(new DateTimeImmutable);
	}
}
