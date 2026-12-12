<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final readonly class WebPushAddress
{
	public function __construct(
		public int $id,
		public int $owner,
		public string $endpoint,
		public string $p256dh,
		public string $auth,
	) {
	}
}
