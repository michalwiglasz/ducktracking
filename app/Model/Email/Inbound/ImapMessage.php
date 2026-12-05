<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

final readonly class ImapMessage
{
	public function __construct(
		public string $eml,
		public \DateTimeImmutable $receivedAt,
	) {}
}
