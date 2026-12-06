<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFetcher, TrackingHttpClient};

final class BalikovnaTrackingFetcher implements TrackingFetcher
{
	public function __construct(private TrackingHttpClient $http) {}

	public function carrier(): string
	{
		return 'balikovna';
	}

	public function fetch(string $number, float $deadline): TrackingDocument
	{
		return $this->http->request('https://www.balikovna.cz/o/cpb/package/' . rawurlencode($number), 'application/json', $deadline);
	}
}
