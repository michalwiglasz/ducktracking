<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use Nette\Database\Connection;
use Nette\Database\Row;

final class ShipmentRepository
{
    public function __construct(private Connection $db) {}

    private const ARCHIVED = "status = 'delivered' AND COALESCE(status_at, created_at) < UTC_TIMESTAMP() - INTERVAL 3 DAY";

    private const CURRENT_NOTICE = "(SELECT e.event_kind FROM shipment_events e WHERE e.shipment_id = s.id
        AND e.source = 'email' AND e.status = s.status AND COALESCE(e.occurred_at, e.received_at) = s.last_notice_at
        ORDER BY e.id DESC LIMIT 1) AS current_notice";

    /** @return list<Row> */
    public function overview(int $owner): array
    {
        return $this->db->fetchAll('SELECT s.*, ' . self::CURRENT_NOTICE . ' FROM shipments s WHERE user_id = ? AND NOT (' . self::ARCHIVED . ')
            ORDER BY COALESCE(status_at, created_at) DESC, id DESC', $owner);
    }

    /** @return list<Row> */
    public function archive(int $owner): array
    {
        return $this->db->fetchAll('SELECT * FROM shipments WHERE user_id = ? AND ' . self::ARCHIVED . '
            ORDER BY COALESCE(status_at, created_at) DESC, id DESC', $owner);
    }

    public function owned(int $owner, int $id): Row
    {
        return $this->db->fetch('SELECT s.*, ' . self::CURRENT_NOTICE . ', EXISTS(SELECT 1 FROM shipment_pickup_credentials c WHERE s.status <> \'delivered\' AND c.shipment_id = s.id
            AND (c.expires_at IS NULL OR c.expires_at > UTC_TIMESTAMP())) AS has_pin
            FROM shipments s WHERE s.user_id = ? AND s.id = ?', $owner, $id)
            ?? throw new DomainException('Zásilka nebyla nalezena.');
    }

    /** @return list<Row> */
    public function history(int $owner, int $id): array
    {
        return $this->db->fetchAll('SELECT e.* FROM shipment_events e JOIN shipments s ON s.id = e.shipment_id
            WHERE s.user_id = ? AND s.id = ? ORDER BY COALESCE(e.occurred_at, e.received_at) DESC, e.id DESC',
            $owner, $id);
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
