<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

use Nette\Database\Connection;

final class UserRepository
{
	public function __construct(private Connection $db) {}

	public function create(string $name, string $hash): void
	{
		$this->db->query('INSERT INTO users ?', ['username' => $name, 'password_hash' => $hash]);
	}

	public function lock(int $owner): bool
	{
		return (bool) $this->db->fetchField('SELECT id FROM users WHERE id = ? FOR UPDATE', $owner);
	}

	public function byName(string $name): ?User
	{
		$row = $this->db->fetch('SELECT id, username, password_hash FROM users WHERE username = ?', $name);
		return $row ? new User($row->id, $row->username, $row->password_hash) : null;
	}

	public function rehash(User $user, string $hash): void
	{
		$this->db->query('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?', $hash, $user->id, $user->passwordHash);
	}
}
