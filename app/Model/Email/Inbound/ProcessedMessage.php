<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

final readonly class ProcessedMessage
{
	/** @param list<int> $notificationIds */
	public function __construct(
		public DeliveryOutcome $outcome,
		public array $notificationIds = [],
	) {}
}
