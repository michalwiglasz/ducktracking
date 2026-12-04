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
        $nonce = random_bytes(24);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pin, (string) $id, $nonce, $this->key);
        $result = $this->db->query("INSERT INTO shipment_pickup_credentials
            (shipment_id, ciphertext, nonce, source, effective_at, updated_at, expires_at)
            SELECT id, ?, ?, 'manual', UTC_TIMESTAMP(), UTC_TIMESTAMP(), pickup_until FROM shipments
            WHERE user_id = ? AND id = ? AND status <> ?
            ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext), nonce = VALUES(nonce), source = 'manual',
            effective_at = VALUES(effective_at), updated_at = VALUES(updated_at), expires_at = VALUES(expires_at)",
            $cipher, $nonce, $owner, $id, ShipmentStatus::Delivered->value);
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
        $pin = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($row->ciphertext, (string) $id, $row->nonce, $this->key);
        return $pin === false ? throw new \RuntimeException('Nelze načíst výdejní kód.') : $pin;
    }

    public function remove(int $owner, int $id): void
    {
        $this->db->query('DELETE c FROM shipment_pickup_credentials c JOIN shipments s ON s.id = c.shipment_id
            WHERE s.user_id = ? AND s.id = ?', $owner, $id);
    }
}
