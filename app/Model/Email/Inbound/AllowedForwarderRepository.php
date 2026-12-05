<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use Nette\Database\Connection;

final class AllowedForwarderRepository
{
	public function __construct(private Connection $db) {}

	public function addresses(int $owner): array
	{
		$rows = $this->db->fetchAll('SELECT address FROM allowed_forwarders WHERE user_id = ? ORDER BY address', $owner);
		return array_map(static fn($row) => new AllowedForwarder($owner, $row->address), $rows);
	}

	public function add(AllowedForwarder $forwarder): void
	{
		$this->db->query('INSERT INTO allowed_forwarders (user_id, address) VALUES (?, ?)
			ON DUPLICATE KEY UPDATE address = VALUES(address)', $forwarder->owner, $forwarder->address);
	}

	public function remove(int $owner, string $address): void
	{
		$this->db->query('DELETE FROM allowed_forwarders WHERE user_id = ? AND address = ?', $owner, $address);
	}

	public function contains(int $owner, string $address): bool
	{
		return (bool) $this->db->fetchField('SELECT 1 FROM allowed_forwarders WHERE user_id = ? AND address = ?', $owner, $address);
	}
}
