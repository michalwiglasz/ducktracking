<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

interface NotificationPushTransport
{
	public function send(#[\SensitiveParameter] WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult;
}
