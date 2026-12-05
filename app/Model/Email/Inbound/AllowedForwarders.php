<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use Nette\Database\Connection;

final class AllowedForwarders
{
	public function __construct(private Connection $db)
	{
	}


	public function addresses(int $owner): array
	{
		return array_column($this->db->fetchAll('SELECT address FROM allowed_forwarders WHERE user_id = ? ORDER BY address', $owner), 'address');
	}


	public function add(int $owner, string $address): void
	{
		$address = $this->normalize($address) ?? throw new DomainException('Zadejte platnou e-mailovou adresu.');
		$this->db->query('INSERT INTO allowed_forwarders (user_id, address) VALUES (?, ?)
			ON DUPLICATE KEY UPDATE address = VALUES(address)', $owner, $address);
	}


	public function remove(int $owner, string $address): void
	{
		$this->db->query('DELETE FROM allowed_forwarders WHERE user_id = ? AND address = ?', $owner, $this->normalize($address));
	}


	public function permits(int $owner, ?string $address): bool
	{
		$address = $this->normalize($address ?? '');
		return $address !== null && (bool) $this->db->fetchField(
			'SELECT 1 FROM allowed_forwarders WHERE user_id = ? AND address = ?', $owner, $address,
		);
	}


	private function normalize(string $address): ?string
	{
		$address = trim($address);
		if (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
			return null;
		}

		$domain = strrpos($address, '@') + 1;
		return substr($address, 0, $domain) . strtolower(substr($address, $domain));
	}
}
