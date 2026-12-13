<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DuckTracking\Model\Shipment\Shipment;
use InvalidArgumentException;

final class NotificationPayloadFactory
{
	public function __construct(private bool $allowLocalHttp = false) {}


	public function create(NotificationDelivery $delivery, Shipment $shipment, string $baseUrl): NotificationPushPayload
	{
		$body = $shipment->carrier->label;
		$place = $shipment->getPickupPlace();
		if ($place !== null) {
			$body .= ': ' . $place;
		}
		$navigate = $this->buildUrl($baseUrl, '/shipments/' . $shipment->id);
		return new NotificationPushPayload($delivery->kind->title($shipment), $body, $navigate, $this->tagFor($delivery));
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
