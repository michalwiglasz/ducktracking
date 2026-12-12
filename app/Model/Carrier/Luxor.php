<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\Shipment;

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
		return $pickupCode ?? $shipment->orderReference ?? null;
	}
}
