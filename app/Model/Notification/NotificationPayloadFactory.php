<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use InvalidArgumentException;

final class NotificationPayloadFactory
{
	public function __construct(private bool $allowLocalHttp = false) {}


	public function create(NotificationDelivery $delivery, string $baseUrl): NotificationPushPayload
	{
		$navigate = $this->buildUrl($baseUrl, '/shipments/' . $delivery->shipmentId);
		return new NotificationPushPayload('DuckTracking', $delivery->kind->title(), $navigate, $this->tagFor($delivery));
	}


	public function createTest(string $baseUrl): NotificationPushPayload
	{
		$navigate = $this->buildUrl($baseUrl, '/settings/notifications');
		return new NotificationPushPayload('DuckTracking', 'Zkušební oznámení', $navigate, $this->createTag('ducktracking-test'));
	}


	private function buildUrl(string $baseUrl, string $path): string
	{
		if (!WebPushAddress::isValidBaseUrl($baseUrl, $this->allowLocalHttp)) {
			throw new InvalidArgumentException('Invalid notification base URL.');
		}

		return rtrim($baseUrl, '/') . $path;
	}


	public function tagFor(NotificationDelivery $delivery): string
	{
		return $this->createTag($delivery->id . ':' . $delivery->kind->value);
	}


	private function createTag(string $key): string
	{
		return substr(hash('sha256', $key), 0, 32);
	}
}
