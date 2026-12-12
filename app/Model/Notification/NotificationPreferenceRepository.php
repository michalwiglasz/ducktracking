<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Nette\Database\Connection;

final class NotificationPreferenceRepository
{
	public function __construct(private Connection $db)
	{
	}


	public function findForOwner(int $owner): ?NotificationPreference
	{
		$row = $this->db->fetch('SELECT user_id, new_shipment, ready_for_pickup FROM notification_preferences WHERE user_id = ?', $owner);
		return $row === null ? null : new NotificationPreference(
			(int) $row->user_id,
			(bool) $row->new_shipment,
			(bool) $row->ready_for_pickup,
		);
	}


	public function save(int $owner, bool $newShipment, bool $readyForPickup): void
	{
		$this->db->query('INSERT INTO notification_preferences (user_id, new_shipment, ready_for_pickup, updated_at)
			VALUES (?, ?, ?, UTC_TIMESTAMP())
			ON DUPLICATE KEY UPDATE new_shipment = VALUES(new_shipment), ready_for_pickup = VALUES(ready_for_pickup), updated_at = UTC_TIMESTAMP()',
			$owner,
			$newShipment,
			$readyForPickup,
		);
	}
}
