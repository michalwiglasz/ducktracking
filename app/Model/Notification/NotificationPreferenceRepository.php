<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Nette\Database\Connection;
use Nette\Utils\Json;
use UnexpectedValueException;

final class NotificationPreferenceRepository
{
	public function __construct(private Connection $db)
	{
	}


	public function findForOwner(int $owner): ?NotificationPreference
	{
		$row = $this->db->fetch('SELECT user_id, new_shipment, ready_for_pickup, disabled_carriers FROM notification_preferences WHERE user_id = ?', $owner);
		if ($row === null) {
			return null;
		}
		$disabledCarriers = Json::decode($row->disabled_carriers);
		if (!is_array($disabledCarriers) || array_filter($disabledCarriers, is_string(...)) !== $disabledCarriers) {
			throw new UnexpectedValueException('Invalid notification carrier preferences.');
		}

		return new NotificationPreference(
			(int) $row->user_id,
			(bool) $row->new_shipment,
			(bool) $row->ready_for_pickup,
			$disabledCarriers,
		);
	}


	/** @param list<string>|null $disabledCarriers */
	public function save(int $owner, bool $newShipment, bool $readyForPickup, ?array $disabledCarriers = null): void
	{
		$carriersJson = $disabledCarriers === null ? null : Json::encode($disabledCarriers);
		$this->db->query('INSERT INTO notification_preferences (user_id, new_shipment, ready_for_pickup, disabled_carriers, updated_at)
			VALUES (?, ?, ?, COALESCE(?, JSON_ARRAY()), UTC_TIMESTAMP())
			ON DUPLICATE KEY UPDATE new_shipment = VALUES(new_shipment), ready_for_pickup = VALUES(ready_for_pickup),
				disabled_carriers = COALESCE(?, disabled_carriers), updated_at = UTC_TIMESTAMP()',
			$owner,
			$newShipment,
			$readyForPickup,
			$carriersJson,
			$carriersJson,
		);
	}
}
