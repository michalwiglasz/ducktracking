<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFailure, TrackingFetcher, TrackingHttpClient};
use Nette\Caching\{Cache, Storage};
use Nette\Utils\Strings;

final class PplTrackingFetcher implements TrackingFetcher
{
	private Cache $cache;
	private bool $refreshed = false;
	private const Base = 'https://api.dhl.com/ecs/ppl/webapi';

	public function __construct(private TrackingHttpClient $http, Storage $storage)
	{
		$this->cache = new Cache($storage, 'ppl-widget');
	}

	public function carrier(): string
	{
		return 'ppl';
	}

	public function fetch(string $number, float $deadline): TrackingDocument
	{
		$key = $this->cache->load('key') ?? $this->refresh($deadline);
		try {
			return $this->track($number, $deadline, $key);
		} catch (TrackingFailure $e) {
			if ($this->refreshed || !in_array($e->getMessage(), ['http_401', 'http_403'], true)) {
				throw $e;
			}
			$updated = $this->refresh($deadline);
			if ($updated === $key) {
				throw $e;
			}
			return $this->track($number, $deadline, $updated);
		}
	}

	private function refresh(float $deadline): string
	{
		$this->refreshed = true;
		$config = $this->http->request('https://www.ppl.cz/shipmenttrackingwidget/configuration.js', '*/*', $deadline);
		if (($base = Strings::match($config->body, '~"WIDGET_API_URL"\s*:\s*"([^"]+)"~')) === null || $base[1] !== self::Base
			|| ($key = Strings::match($config->body, '~"APIGEE_WIDGET_KEY"\s*:\s*"([a-zA-Z0-9_-]{1,256})"~')) === null) {
			throw new TrackingFailure('invalid_widget');
		}
		$this->cache->save('key', $key[1], [Cache::Expire => '6 hours']);
		return $key[1];
	}

	private function track(string $number, float $deadline, #[\SensitiveParameter] string $key): TrackingDocument
	{
		return $this->http->request(self::Base . '/TrackAndTrace/' . rawurlencode($number), 'application/json', $deadline,
			['Content-Type: application/json-patch+json', 'dhl-api-key: ' . $key], '{}');
	}
}
