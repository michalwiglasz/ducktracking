<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFetcher, TrackingHttpClient};

final class ZasilkovnaTrackingFetcher implements TrackingFetcher
{
	public function __construct(private TrackingHttpClient $http) {}

	public function carrier(): string
	{
		return 'zasilkovna';
	}

	public function fetch(string $number, float $deadline): TrackingDocument
	{
		return $this->http->request('https://tracking.packeta.com/cs/' . rawurlencode($number), 'text/html,application/xhtml+xml', $deadline);
	}
}
