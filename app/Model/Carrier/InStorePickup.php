<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\ShipmentStatus;

final class InStorePickup extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('in_store_pickup', 'Osobní odběr', []);
	}

	public function beforeCreate(array $fields): array
	{
		$fields['status'] = ShipmentStatus::ReadyForPickup->value;
		return $fields;
	}
}
