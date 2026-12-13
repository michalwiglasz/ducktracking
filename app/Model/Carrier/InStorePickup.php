<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Http\Url;
use Nette\Utils\Strings;

final class InStorePickup extends Carrier
{
	public const UsesOrderReference = true;
	public const AllowAnyHostInTrackingUrl = true;

	public function __construct()
	{
		parent::__construct('in_store_pickup', 'Osobní odběr', []);
	}

	public function beforeCreate(array $fields): array
	{
		$fields['status'] = ShipmentStatus::ReadyForPickup->value;

		if (!$fields['sender'] && $fields['tracking_url']) {
			$url = new Url($fields['tracking_url']);
			$fields['sender'] = Strings::replace($url->host, '#^www\.#', '');
		}

		return $fields;
	}
}
