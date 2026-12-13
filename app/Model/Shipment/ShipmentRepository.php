<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, TrackingRegistry};
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Email\NoticeNeedsReview;
use DuckTracking\Model\Security\UserRepository;
use Nette\Database\Connection;
use Nette\Database\Row;

final class ShipmentRepository
{
	public function __construct(private Connection $db, private CarrierRegistry $carriers, private UserRepository $users, private ShipmentTrackingCheckRepository $checks, private TrackingRegistry $tracking) {}

	private const ARCHIVE_CUTOFF = 'UTC_TIMESTAMP() - INTERVAL 3 DAY';

	private const CURRENT_NOTICE = "(SELECT e.event_kind FROM shipment_events e WHERE e.shipment_id = s.id
		AND e.source = 'email' AND e.status = s.status AND e.event_at = s.last_notice_at
		ORDER BY e.id DESC LIMIT 1) AS current_notice";

	private const CODE_MASK = "(SELECT c.display_mask FROM shipment_pickup_credentials c WHERE c.shipment_id = s.id
		AND s.status NOT IN ('delivered', 'cancelled') AND (c.expires_at IS NULL OR c.expires_at > UTC_TIMESTAMP())) AS code_mask";

	/** @return list<Shipment> */
	public function overview(int $owner): array
	{
		$open = array_filter(ShipmentStatus::cases(), static fn(ShipmentStatus $s) => !$s->isClosed() && $s !== ShipmentStatus::ReadyForPickup);
		$rows = $this->db->fetchAll('SELECT s.*, ' . self::CURRENT_NOTICE . ', ' . self::CODE_MASK . '
			FROM shipments s WHERE s.user_id = ? AND (s.status IN (?) OR (s.status IN (?) AND s.status_at >= ' . self::ARCHIVE_CUTOFF . ')
			OR (s.status = ? AND (s.pickup_until IS NULL OR s.pickup_until >= ' . self::ARCHIVE_CUTOFF . ')))
			ORDER BY s.status_at DESC, s.id DESC', $owner, array_column($open, 'value'), ShipmentStatus::ClosedValues, ShipmentStatus::ReadyForPickup->value);
		return array_map($this->mapShipment(...), $rows);
	}

	/** @return list<Shipment> */
	public function archive(int $owner): array
	{
		$rows = $this->db->fetchAll('SELECT s.* FROM shipments s WHERE s.user_id = ? AND
			((s.status IN (?) AND s.status_at < ' . self::ARCHIVE_CUTOFF . ') OR (s.status = ? AND s.pickup_until < ' . self::ARCHIVE_CUTOFF . '))
			ORDER BY s.status_at DESC, s.id DESC', $owner, ShipmentStatus::ClosedValues, ShipmentStatus::ReadyForPickup->value);
		return array_map($this->mapShipment(...), $rows);
	}

	public function owned(int $owner, int $id, bool $forUpdate = false): Shipment
	{
		if ($forUpdate) {
			$this->users->lock($owner);
		}
		$row = $this->db->fetch('SELECT s.*, ' . self::CURRENT_NOTICE . ', ' . self::CODE_MASK . '
			FROM shipments s WHERE s.user_id = ? AND s.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), $owner, $id)
			?? throw new DomainException('Zásilka nebyla nalezena.');
		return $this->mapShipment($row);
	}

	public function findCarrierCode(int $owner, int $id): ?string
	{
		return $this->db->fetchField('SELECT carrier FROM shipments WHERE user_id = ? AND id = ?', $owner, $id);
	}

	public function findForImport(int $owner, string $carrier, ?string $number, ?string $order): ?Shipment
	{
		$this->users->lock($owner);
		if ($number !== null) {
			$row = $this->db->fetch('SELECT * FROM shipments WHERE user_id = ? AND carrier = ? AND tracking_key = ? FOR UPDATE',
				$owner, $carrier, $number);
		} else {
			$matches = $this->db->fetchAll('SELECT * FROM shipments WHERE user_id = ? AND carrier = ? AND order_reference = ? LIMIT 2 FOR UPDATE',
				$owner, $carrier, $order);
			if (count($matches) > 1) {
				throw new NoticeNeedsReview('Objednávka má více zásilek. Avízo nelze jednoznačně přiřadit.');
			}
			$row = $matches[0] ?? null;
		}
		return $row ? $this->mapShipment($row) : null;
	}

	public function orderReferenceExists(int $owner, string $carrier, string $order): bool
	{
		$this->users->lock($owner);
		return $this->db->fetchField('SELECT id FROM shipments WHERE user_id = ? AND carrier = ? AND order_reference = ? LIMIT 1 FOR UPDATE',
			$owner, $carrier, $order) !== null;
	}

	private function mapShipment(Row $row): Shipment
	{
		return Shipment::fromRow($row, $this->carriers->get($row->carrier));
	}

	public function save(int $owner, ?int $id, array $values): int
	{
		$this->users->lock($owner);
		if ($id === null) {
			$this->db->query('INSERT INTO shipments ?', $values + ['user_id' => $owner, 'status_at' => new \DateTimeImmutable]);
			$id = (int) $this->db->getInsertId();
			$this->checks->reset($id, ($values['tracking_key'] ?? '') !== '' && in_array($values['carrier'], $this->tracking->carriers(), true));
			return $id;
		}
		$old = $this->owned($owner, $id);
		$this->db->query('UPDATE shipments SET ? WHERE user_id = ? AND id = ?', $values, $owner, $id);
		if (array_key_exists('tracking_number', $values) && ($old->trackingNumber !== $values['tracking_number'] || $old->carrier->code !== $values['carrier'])) {
			$this->checks->reset($id, ($values['tracking_key'] ?? '') !== '' && in_array($values['carrier'], $this->tracking->carriers(), true));
		} else {
			$this->checks->changed($id);
		}
		return $id;
	}

	public function markReceived(int $owner, int $id): bool
	{
		if ($this->owned($owner, $id)->status === ShipmentStatus::Cancelled) {
			throw new DomainException('Stornovanou zásilku nelze potvrdit jako převzatou.');
		}
		return (bool) $this->db->query("UPDATE shipments SET status_before_delivery = status, status = ?, status_at = UTC_TIMESTAMP()
			WHERE user_id = ? AND id = ? AND status NOT IN (?)", ShipmentStatus::Delivered->value, $owner, $id, ShipmentStatus::ClosedValues)->getRowCount();
	}

	public function undoReceipt(int $owner, int $id): ?ShipmentStatus
	{
		$row = $this->db->fetch('SELECT status, status_before_delivery, carrier, tracking_key FROM shipments WHERE user_id = ? AND id = ? FOR UPDATE', $owner, $id)
			?? throw new DomainException('Zásilka nebyla nalezena.');
		if ($row->status !== ShipmentStatus::Delivered->value || $row->status_before_delivery === null) {
			return null;
		}
		$previous = ShipmentStatus::from($row->status_before_delivery);
		$this->db->query('UPDATE shipments SET status = ?, status_before_delivery = NULL, status_at = UTC_TIMESTAMP()
			WHERE user_id = ? AND id = ?', $previous->value, $owner, $id);
		if ($row->tracking_key !== null && in_array($row->carrier, $this->tracking->carriers(), true)) {
			$this->checks->resume($id);
		}
		return $previous;
	}

	public function delete(int $owner, int $id): bool
	{
		$this->owned($owner, $id);
		return (bool) $this->db->query('DELETE FROM shipments WHERE user_id = ? AND id = ?', $owner, $id)->getRowCount();
	}
}
