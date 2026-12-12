<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final readonly class NotificationTransportResult
{
	public function __construct(
		public NotificationTransportOutcome $outcome,
		public ?int $retryAfter = null,
	) {}
}
