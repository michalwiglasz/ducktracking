<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

use Nette\Database\Connection;

final class LoginLimitService
{
	public function __construct(private Connection $db, private LoginLimitRepository $limits, private string $key) {}

	public function allowAttempt(string $name, string $address): bool
	{
		return $this->db->transaction(function () use ($name, $address) {
			$allowed = true;
			foreach (['account' => mb_strtolower($name), 'address' => $address] as $scope => $value) {
				$digest = hash_hmac('sha256', $value, $this->key, true);
				$limit = $this->limits->increment($scope, $digest);
				$allowed = $allowed && $limit->attempts <= ($scope === 'account' ? 10 : 50);
			}
			return $allowed;
		});
	}
}
