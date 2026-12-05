<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

final readonly class LoginLimit
{
	public function __construct(public string $scope, public int $attempts) {}
}
