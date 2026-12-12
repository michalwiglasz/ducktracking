<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use Nette\Database\Connection;

final class PickupCredentialRepository
{
	public function __construct(private Connection $db) {}

	public function isManual(int $owner, int $id): bool
	{
		return $this->db->fetchField("SELECT c.source FROM shipment_pickup_credentials c JOIN shipments s ON s.id = c.shipment_id
			WHERE s.user_id = ? AND s.id = ? FOR UPDATE", $owner, $id) === 'manual';
	}

	public function store(int $owner, int $id, string $mask, string $cipher, string $nonce, string $source, \DateTimeImmutable $at): void
	{
		$result = $this->db->query("INSERT INTO shipment_pickup_credentials
			(shipment_id, display_mask, ciphertext, nonce, source, effective_at, updated_at, expires_at)
			SELECT id, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), pickup_until FROM shipments
			WHERE user_id = ? AND id = ? AND status NOT IN (?)
			ON DUPLICATE KEY UPDATE display_mask = VALUES(display_mask), ciphertext = VALUES(ciphertext), nonce = VALUES(nonce), source = VALUES(source),
			effective_at = VALUES(effective_at), updated_at = VALUES(updated_at), expires_at = VALUES(expires_at)",
			$mask, $cipher, $nonce, $source, $at, $owner, $id, ShipmentStatus::ClosedValues);
		if (!$result->getRowCount()) {
			throw new \DomainException('Pro tuto zásilku nelze uložit výdejní kód.');
		}
	}

	public function findActive(int $owner, int $id): ?PickupCredential
	{
		$row = $this->db->fetch("SELECT c.* FROM shipment_pickup_credentials c JOIN shipments s ON s.id = c.shipment_id
			WHERE s.user_id = ? AND s.id = ? AND s.status NOT IN (?) AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())", $owner, $id, ShipmentStatus::ClosedValues);
		return $row ? new PickupCredential($row->shipment_id, $row->ciphertext, $row->nonce) : null;
	}

	public function activeForOwner(int $owner): iterable
	{
		foreach ($this->db->query('SELECT c.shipment_id, c.ciphertext, c.nonce FROM shipment_pickup_credentials c
			JOIN shipments s ON s.id = c.shipment_id WHERE s.user_id = ? AND s.status NOT IN (?)
			AND (c.expires_at IS NULL OR c.expires_at > UTC_TIMESTAMP())', $owner, ShipmentStatus::ClosedValues) as $row) {
			yield new PickupCredential($row->shipment_id, $row->ciphertext, $row->nonce);
		}
	}

	public function expireAt(int $owner, int $id, \DateTimeImmutable $until): void
	{
		$this->db->query('UPDATE shipment_pickup_credentials c JOIN shipments s ON s.id=c.shipment_id
			SET c.expires_at=? WHERE s.user_id=? AND s.id=?', $until, $owner, $id);
	}

	public function purgeExpired(): void
	{
		$this->db->query('DELETE FROM shipment_pickup_credentials WHERE expires_at <= UTC_TIMESTAMP() LIMIT 50');
	}
}
