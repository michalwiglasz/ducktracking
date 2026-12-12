<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Database\Connection;

final class ShipmentTrackingCheckRepository
{
	public function __construct(private Connection $db) {}

	public function acquire(): bool
	{
		return (bool) $this->db->fetchField("SELECT GET_LOCK('ducktracking-carrier-checks', 0)");
	}

	public function release(): void
	{
		$this->db->fetchField("SELECT RELEASE_LOCK('ducktracking-carrier-checks')");
	}

	public function reset(int $id, bool $enabled): void
	{
		$this->db->query('DELETE FROM shipment_tracking_checks WHERE shipment_id=?', $id);
		if ($enabled) {
			$this->db->query('INSERT INTO shipment_tracking_checks (shipment_id,next_check_at,revision) VALUES (?, UTC_TIMESTAMP(), ?)', $id, random_int(1, PHP_INT_MAX >> 1));
		}
	}

	public function changed(int $id): void
	{
		$this->db->query('UPDATE shipment_tracking_checks SET revision=revision+1 WHERE shipment_id=?', $id);
	}

	public function resume(int $id): void
	{
		$this->db->query('INSERT INTO shipment_tracking_checks (shipment_id,next_check_at) VALUES (?, UTC_TIMESTAMP())
			ON DUPLICATE KEY UPDATE next_check_at=UTC_TIMESTAMP(), revision=revision+1, snapshot_hash=NULL', $id);
	}

	public function next(array $carriers): ?ShipmentTrackingCheck
	{
		if (!$carriers) {
			return null;
		}
		$row = $this->db->fetch("SELECT c.*, s.user_id, s.carrier, s.tracking_key FROM shipment_tracking_checks c
			JOIN shipments s ON s.id=c.shipment_id WHERE c.next_check_at <= UTC_TIMESTAMP()
			AND s.status NOT IN (?) AND s.carrier IN (?) AND s.tracking_key IS NOT NULL
			AND (s.status <> 'ready_for_pickup' OR s.pickup_until IS NULL OR s.pickup_until >= UTC_TIMESTAMP() - INTERVAL 7 DAY)
			ORDER BY c.next_check_at,c.shipment_id LIMIT 1", ShipmentStatus::ClosedValues, $carriers);
		return $row ? ShipmentTrackingCheck::fromRow($row) : null;
	}

	public function matches(ShipmentTrackingCheck $check): bool
	{
		return (bool) $this->db->fetchField('SELECT shipment_id FROM shipment_tracking_checks WHERE shipment_id=? AND revision=? FOR UPDATE',
			$check->id, $check->revision);
	}

	public function succeeded(ShipmentTrackingCheck $check, string $hash, ?\DateTimeImmutable $next): void
	{
		$this->db->query('UPDATE shipment_tracking_checks SET last_attempt_at=UTC_TIMESTAMP(), last_success_at=UTC_TIMESTAMP(),
			last_error=NULL, failures=0, snapshot_hash=?, revision=revision+1, next_check_at=? WHERE shipment_id=?', $hash, $next, $check->id);
	}

	public function failed(ShipmentTrackingCheck $check, string $reason, int $delay): void
	{
		$this->db->query('UPDATE shipment_tracking_checks SET last_attempt_at=UTC_TIMESTAMP(), failures=failures+1, last_error=?,
			next_check_at=TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()) WHERE shipment_id=? AND revision=?',
			$reason, $delay, $check->id, $check->revision);
	}
}
