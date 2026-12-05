<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

final readonly class User
{
	public function __construct(public int $id, public string $username, public string $passwordHash) {}
}
