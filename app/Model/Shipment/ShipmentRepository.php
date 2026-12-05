<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Nette\Database\Connection;
use Nette\Database\Row;

final class ShipmentRepository
{
    public function __construct(private Connection $db, private CarrierRegistry $carriers) {}

    private const ARCHIVE_CUTOFF = 'UTC_TIMESTAMP() - INTERVAL 3 DAY';

    private const CURRENT_NOTICE = "(SELECT e.event_kind FROM shipment_events e WHERE e.shipment_id = s.id
        AND e.source = 'email' AND e.status = s.status AND e.event_at = s.last_notice_at
        ORDER BY e.id DESC LIMIT 1) AS current_notice";

    private const CODE_MASK = "(SELECT c.display_mask FROM shipment_pickup_credentials c WHERE c.shipment_id = s.id
        AND s.status <> 'delivered' AND (c.expires_at IS NULL OR c.expires_at > UTC_TIMESTAMP())) AS code_mask";

    /** @return list<Shipment> */
    public function overview(int $owner): array
    {
        $open = array_filter(ShipmentStatus::cases(), static fn(ShipmentStatus $s) => !in_array($s,
            [ShipmentStatus::Delivered, ShipmentStatus::ReadyForPickup], true));
        $rows = $this->db->fetchAll('SELECT s.*, ' . self::CURRENT_NOTICE . ', ' . self::CODE_MASK . '
            FROM shipments s WHERE s.user_id = ? AND (s.status IN (?) OR (s.status = ? AND s.status_at >= ' . self::ARCHIVE_CUTOFF . ')
            OR (s.status = ? AND s.pickup_until >= ' . self::ARCHIVE_CUTOFF . '))
            ORDER BY s.status_at DESC, s.id DESC', $owner, array_column($open, 'value'), ShipmentStatus::Delivered->value, ShipmentStatus::ReadyForPickup->value);
        return array_map($this->mapShipment(...), $rows);
    }

    /** @return list<Shipment> */
    public function archive(int $owner): array
    {
        $rows = $this->db->fetchAll('SELECT s.* FROM shipments s WHERE s.user_id = ? AND
            ((s.status = ? AND s.status_at < ' . self::ARCHIVE_CUTOFF . ') OR (s.status = ? AND s.pickup_until < ' . self::ARCHIVE_CUTOFF . '))
            ORDER BY s.status_at DESC, s.id DESC', $owner, ShipmentStatus::Delivered->value, ShipmentStatus::ReadyForPickup->value);
        return array_map($this->mapShipment(...), $rows);
    }

    public function owned(int $owner, int $id): Shipment
    {
        $row = $this->db->fetch('SELECT s.*, ' . self::CURRENT_NOTICE . ', ' . self::CODE_MASK . '
            FROM shipments s WHERE s.user_id = ? AND s.id = ?', $owner, $id)
            ?? throw new DomainException('Zásilka nebyla nalezena.');
        return $this->mapShipment($row);
    }

    public function findForImport(int $owner, string $carrier, ?string $number, ?string $order): ?Shipment
    {
        $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', $owner);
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

    private function mapShipment(Row $row): Shipment
    {
        return Shipment::fromRow($row, $this->carriers->get($row->carrier));
    }

    /** @return list<ShipmentEvent> */
    public function history(int $owner, int $id): array
    {
        $rows = $this->db->fetchAll('SELECT e.* FROM shipment_events e JOIN shipments s ON s.id = e.shipment_id
            WHERE s.user_id = ? AND s.id = ? ORDER BY e.event_at DESC, e.id DESC', $owner, $id);
        return array_map(ShipmentEvent::fromRow(...), $rows);
    }

    public function save(int $owner, ?int $id, array $values): int
    {
        $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', $owner);
        if ($id === null) {
            $this->db->query('INSERT INTO shipments ?', $values + ['user_id' => $owner, 'status_at' => new \DateTimeImmutable]);
            return (int) $this->db->getInsertId();
        }
        $this->owned($owner, $id);
        $this->db->query('UPDATE shipments SET ? WHERE user_id = ? AND id = ?', $values, $owner, $id);
        return $id;
    }

    public function markReceived(int $owner, int $id): bool
    {
        $this->owned($owner, $id);
        return (bool) $this->db->query("UPDATE shipments SET status_before_delivery = status, status = ?, status_at = UTC_TIMESTAMP()
            WHERE user_id = ? AND id = ? AND status <> ?", ShipmentStatus::Delivered->value, $owner, $id, ShipmentStatus::Delivered->value)->getRowCount();
    }

    public function undoReceipt(int $owner, int $id): ?ShipmentStatus
    {
        $row = $this->db->fetch('SELECT status, status_before_delivery FROM shipments WHERE user_id = ? AND id = ? FOR UPDATE', $owner, $id)
            ?? throw new DomainException('Zásilka nebyla nalezena.');
        if ($row->status !== ShipmentStatus::Delivered->value || $row->status_before_delivery === null) {
            return null;
        }
        $previous = ShipmentStatus::from($row->status_before_delivery);
        $this->db->query('UPDATE shipments SET status = ?, status_before_delivery = NULL, status_at = UTC_TIMESTAMP()
            WHERE user_id = ? AND id = ?', $previous->value, $owner, $id);
        return $previous;
    }

    public function recordManualEvent(int $id, ShipmentStatus $status, ?string $kind = null): void
    {
        $this->db->query('INSERT INTO shipment_events ?', [
            'shipment_id' => $id, 'source' => 'manual', 'event_kind' => $kind ?? $status->value,
            'event_key' => random_bytes(32), 'occurred_at' => new \DateTimeImmutable, 'status' => $status->value,
        ]);
    }

    public function delete(int $owner, int $id): bool
    {
        $this->owned($owner, $id);
        return (bool) $this->db->query('DELETE FROM shipments WHERE user_id = ? AND id = ?', $owner, $id)->getRowCount();
    }
}
