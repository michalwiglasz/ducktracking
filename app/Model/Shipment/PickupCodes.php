<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use Nette\Database\Connection;

final class PickupCodes
{
    public function __construct(private Connection $db, private string $key) {}

    public function save(int $owner, int $id, string $pin): void
    {
        $this->store($owner, $id, $pin, 'manual', new \DateTimeImmutable);
    }

    public function saveFromEmail(int $owner, int $id, string $pin, \DateTimeImmutable $at): void
    {
        if ($this->db->fetchField("SELECT c.source FROM shipment_pickup_credentials c JOIN shipments s ON s.id = c.shipment_id
            WHERE s.user_id = ? AND s.id = ? FOR UPDATE", $owner, $id) !== 'manual') {
            $this->store($owner, $id, $pin, 'email', $at);
        }
    }

    private function store(int $owner, int $id, string $pin, string $source, \DateTimeImmutable $at): void
    {
        $nonce = random_bytes(24);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pin, (string) $id, $nonce, $this->key);
        $result = $this->db->query("INSERT INTO shipment_pickup_credentials
            (shipment_id, display_mask, ciphertext, nonce, source, effective_at, updated_at, expires_at)
            SELECT id, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), pickup_until FROM shipments
            WHERE user_id = ? AND id = ? AND status <> ?
            ON DUPLICATE KEY UPDATE display_mask = VALUES(display_mask), ciphertext = VALUES(ciphertext), nonce = VALUES(nonce), source = VALUES(source),
            effective_at = VALUES(effective_at), updated_at = VALUES(updated_at), expires_at = VALUES(expires_at)",
            preg_replace('/[^ ]/us', '*', $pin), $cipher, $nonce, $source, $at, $owner, $id, ShipmentStatus::Delivered->value);
        if (!$result->getRowCount()) {
            throw new DomainException('Pro tuto zásilku nelze uložit výdejní kód.');
        }
    }

    public function reveal(int $owner, int $id): string
    {
        $row = $this->db->fetch("SELECT c.* FROM shipment_pickup_credentials c JOIN shipments s ON s.id = c.shipment_id
            WHERE s.user_id = ? AND s.id = ? AND s.status <> ? AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())", $owner, $id, ShipmentStatus::Delivered->value);
        if (!$row) {
            throw new DomainException('Výdejní kód není dostupný.');
        }
        return $this->decrypt($id, $row->ciphertext, $row->nonce);
    }

    /** @return array<int, string> */
    public function activeForOwner(int $owner): array
    {
        $pins = [];
        foreach ($this->db->query('SELECT c.shipment_id, c.ciphertext, c.nonce FROM shipment_pickup_credentials c
            JOIN shipments s ON s.id = c.shipment_id WHERE s.user_id = ? AND s.status <> ?
            AND (c.expires_at IS NULL OR c.expires_at > UTC_TIMESTAMP())', $owner, ShipmentStatus::Delivered->value) as $row) {
            $pins[$row->shipment_id] = $this->decrypt($row->shipment_id, $row->ciphertext, $row->nonce);
        }
        return $pins;
    }

    private function decrypt(int $id, string $ciphertext, string $nonce): string
    {
        $pin = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, (string) $id, $nonce, $this->key);
        return $pin === false ? throw new \RuntimeException('Nelze načíst výdejní kód.') : $pin;
    }

}
