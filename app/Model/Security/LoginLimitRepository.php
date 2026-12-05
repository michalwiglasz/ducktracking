<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

use Nette\Database\Connection;

final class LoginLimitRepository
{
	public function __construct(private Connection $db) {}

	public function increment(string $scope, string $digest): LoginLimit
	{
		$this->db->query('INSERT INTO login_limits VALUES (?, ?, 1, UTC_TIMESTAMP() + INTERVAL 10 MINUTE)
			ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, attempts + 1),
			expires_at = IF(expires_at <= UTC_TIMESTAMP(), VALUES(expires_at), expires_at)', $scope, $digest);
		$count = $this->db->fetchField('SELECT attempts FROM login_limits WHERE scope = ? AND key_hash = ?', $scope, $digest);
		return new LoginLimit($scope, $count);
	}
}
