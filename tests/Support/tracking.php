<?php
declare(strict_types=1);

use Nette\Database\Connection;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheck, ShipmentTrackingCheckRepository, TrackingDocument, TrackingFailure, TrackingHttpClient};

function document(array $data): TrackingDocument
{
	return new TrackingDocument(json_encode($data, JSON_THROW_ON_ERROR), 'application/json', new DateTimeImmutable);
}

function packeta(?string $until, string $status = '2', ?string $place = null, ?string $address = null): TrackingDocument
{
	$record = ['barcode' => 1, 'packetStatusId' => 2, 'storedUntil' => 3, 'canProlong' => 4];
	$data = [$record + ['branchAddress' => 5, 'branchAddressFull' => 6], 'Z0123', $status, $until, '2099-12-31', $place, $address];
	return new TrackingDocument('<script id="__NUXT_DATA__">' . json_encode($data) . '</script>', 'text/html', new DateTimeImmutable);
}

function deliveredPplParcel(): TrackingDocument
{
	$history = [['code' => 'Delivered.Parcelshop', 'eventDate' => '2026-12-03T11:16:31.1100000+01:00'],
		['code' => 'Delivered', 'eventDate' => '2026-12-03T15:12:59.8270000+01:00']];
	return document(['shipmentId' => '0012', 'lastEventCode' => 'Delivered', 'lastEventDate' => $history[1]['eventDate'], 'events' => $history]);
}

final class TrackingHttpStub extends TrackingHttpClient
{
	public array $calls = [];
	public bool $rateLimited = false;

	public function __construct(private TrackingDocument $parcel) {}

	public function request(string $url, string $accept, float $deadline, array $headers = [], ?string $body = null): TrackingDocument
	{
		$this->calls[] = [$headers, $body];
		if (str_ends_with($url, 'configuration.js')) {
			return new TrackingDocument('window.env = {"APIGEE_WIDGET_KEY":"test","WIDGET_API_URL":"https://api.dhl.com/ecs/ppl/webapi"};', 'text/javascript', new DateTimeImmutable);
		}
		if ($this->rateLimited) {
			throw new TrackingFailure('http_429', time() + 7200);
		}
		return $this->parcel;
	}
}

function due(Connection $db, int $id, ShipmentTrackingCheckRepository $checks): ShipmentTrackingCheck
{
	$db->query('UPDATE shipment_tracking_checks SET next_check_at=IF(shipment_id=?, UTC_TIMESTAMP(), NULL)', $id);
	return $checks->next(['zasilkovna','ppl']);
}
