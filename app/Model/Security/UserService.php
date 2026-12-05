<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

use Nette\Security\SimpleIdentity;

final class UserService
{
	public function __construct(private UserRepository $users, private LoginLimitService $limits) {}

	public function create(string $name, string $password): void
	{
		$this->users->create(trim($name), password_hash($password, PASSWORD_DEFAULT));
	}

	public function verify(string $name, string $password, string $address): ?SimpleIdentity
	{
		if (!$this->limits->allowAttempt(trim($name), $address)) {
			return null;
		}
		$user = $this->users->byName(trim($name));
		$hash = $user->passwordHash ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
		if (!password_verify($password, $hash) || !$user) {
			return null;
		}
		if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
			$this->users->rehash($user, password_hash($password, PASSWORD_DEFAULT));
		}
		return new SimpleIdentity($user->id, data: ['username' => $user->username]);
	}
}
