<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use InvalidArgumentException;

final class NotificationPayloadFactory
{
	public function __construct(private bool $allowLocalHttp = false) {}


	public function create(NotificationDelivery $delivery, string $baseUrl): NotificationPushPayload
	{
		if (!WebPushAddress::isValidBaseUrl($baseUrl, $this->allowLocalHttp)) {
			throw new InvalidArgumentException('Invalid notification base URL.');
		}

		$navigate = rtrim($baseUrl, '/') . '/shipments/' . $delivery->shipmentId;
		return new NotificationPushPayload('DuckTracking', $delivery->kind->title(), $navigate, $this->tagFor($delivery));
	}


	public function tagFor(NotificationDelivery $delivery): string
	{
		return substr(hash('sha256', $delivery->id . ':' . $delivery->kind->value), 0, 32);
	}
}
