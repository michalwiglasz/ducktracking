<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

final readonly class AllowedForwarder
{
	public function __construct(public int $owner, public string $address) {}
}
