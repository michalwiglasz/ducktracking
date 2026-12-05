<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

final readonly class PickupCredential
{
	public function __construct(public int $shipmentId, public string $ciphertext, public string $nonce) {}
}
