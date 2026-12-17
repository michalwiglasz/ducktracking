<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DateTimeImmutable;
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Shipment\Shipment;
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Database\Connection;
use Nette\Database\Row;

final class ShipmentTrackingCheckRepository
{
	private const AutomaticallyCheckable = "s.status NOT IN (?) AND s.tracking_key IS NOT NULL
		AND (s.status <> 'ready_for_pickup' OR s.pickup_until IS NULL OR s.pickup_until >= UTC_TIMESTAMP() - INTERVAL 7 DAY)";

	public function __construct(private Connection $db, private CarrierRegistry $carriers) {}

	public function countForOwner(int $owner): int
	{
		return (int) $this->db->fetchField('SELECT COUNT(*) FROM shipment_tracking_checks c
			JOIN shipments s ON s.id=c.shipment_id WHERE s.user_id=?', $owner);
	}

	/** @return list<ShipmentTrackingSummary> */
	public function forOwner(int $owner, int $limit, int $offset): array
	{
		$rows = $this->db->fetchAll('SELECT s.*, c.last_attempt_at, c.last_error,
			CASE WHEN ' . self::AutomaticallyCheckable . ' THEN c.next_check_at END AS scheduled_check_at
			FROM shipment_tracking_checks c JOIN shipments s ON s.id=c.shipment_id
			WHERE s.user_id=? ORDER BY scheduled_check_at IS NULL, scheduled_check_at, s.id DESC LIMIT ? OFFSET ?',
			ShipmentStatus::ClosedValues, $owner, $limit, $offset);
		return array_map(fn(Row $row) => new ShipmentTrackingSummary(
			Shipment::fromRow($row, $this->carriers->get($row->carrier)),
			$row->last_attempt_at === null ? null : DateTimeImmutable::createFromInterface($row->last_attempt_at),
			$row->scheduled_check_at === null ? null : DateTimeImmutable::createFromInterface($row->scheduled_check_at),
			$row->last_error,
		), $rows);
	}

	public function owned(int $owner, int $id): ?ShipmentTrackingCheck
	{
		$row = $this->db->fetch('SELECT c.*, s.user_id, s.carrier, s.tracking_key
			FROM shipment_tracking_checks c JOIN shipments s ON s.id=c.shipment_id
			WHERE s.user_id=? AND s.id=? AND s.tracking_key IS NOT NULL AND s.status NOT IN (?)',
			$owner, $id, ShipmentStatus::ClosedValues);
		return $row ? ShipmentTrackingCheck::fromRow($row) : null;
	}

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
		$row = $this->db->fetch('SELECT c.*, s.user_id, s.carrier, s.tracking_key FROM shipment_tracking_checks c
			JOIN shipments s ON s.id=c.shipment_id WHERE c.next_check_at <= UTC_TIMESTAMP()
			AND ' . self::AutomaticallyCheckable . ' AND s.carrier IN (?)
			ORDER BY c.next_check_at,c.shipment_id LIMIT 1', ShipmentStatus::ClosedValues, $carriers);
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
