<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

final readonly class MailboxSummary
{
	public function __construct(
		public int $id,
		public bool $enabled,
		public string $label,
		public ?string $lastErrorCode,
	) {}
}
