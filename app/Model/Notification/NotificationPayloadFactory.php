<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use InvalidArgumentException;

final class NotificationPayloadFactory
{
	private string $baseUrl;

	public function __construct(string $baseUrl)
	{
		if ($baseUrl === '') {
			$this->baseUrl = '';
			return;
		}
		$parts = parse_url($baseUrl);
		if (($parts['scheme'] ?? null) !== 'https' || !isset($parts['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts))) {
			throw new InvalidArgumentException('Notification base URL must be an absolute HTTPS URL without credentials, query, or fragment.');
		}

		$this->baseUrl = rtrim($baseUrl, '/');
	}


	public function create(NotificationDelivery $delivery): NotificationPushPayload
	{
		if ($this->baseUrl === '') {
			throw new \LogicException('Notification base URL is not configured.');
		}
		$navigate = $this->baseUrl . '/shipments/' . $delivery->shipmentId;
		return new NotificationPushPayload('DuckTracking', $delivery->kind->title(), $navigate, $this->tagFor($delivery));
	}


	public function tagFor(NotificationDelivery $delivery): string
	{
		return substr(hash('sha256', $delivery->id . ':' . $delivery->kind->value), 0, 32);
	}
}
