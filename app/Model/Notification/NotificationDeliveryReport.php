<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final readonly class NotificationDeliveryReport
{
	public function __construct(
		public int $sent = 0,
		public int $failed = 0,
		public int $skipped = 0,
	) {}
}
