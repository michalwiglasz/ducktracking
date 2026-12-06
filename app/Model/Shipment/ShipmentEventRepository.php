<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use Nette\Database\Connection;

final class ShipmentEventRepository
{
	public function __construct(private Connection $db) {}

	/** @return list<ShipmentEvent> */
	public function history(int $owner, int $id): array
	{
		$rows = $this->db->fetchAll('SELECT e.* FROM shipment_events e JOIN shipments s ON s.id = e.shipment_id
			WHERE s.user_id = ? AND s.id = ? ORDER BY e.event_at DESC, e.id DESC', $owner, $id);
		return array_map(ShipmentEvent::fromRow(...), $rows);
	}

	public function containsEmail(int $id, string $key): bool
	{
		return (bool) $this->db->fetchField("SELECT id FROM shipment_events WHERE shipment_id = ? AND source = 'email' AND event_key = ?", $id, $key);
	}

	public function containsTracking(int $id, string $key): bool
	{
		return (bool) $this->db->fetchField("SELECT id FROM shipment_events WHERE shipment_id=? AND source='tracking' AND event_key=?", $id, $key);
	}

	public function record(array $fields): void
	{
		$this->db->query('INSERT INTO shipment_events ?', $fields);
	}
}
