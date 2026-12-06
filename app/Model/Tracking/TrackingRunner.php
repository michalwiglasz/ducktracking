<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use Nette\Caching\{Cache, Storage};

final class TrackingRunner
{
	private Cache $cooldowns;

	public function __construct(
		private TrackingRegistry $registry,
		private ShipmentTrackingCheckRepository $checks,
		private ShipmentTrackingCheckService $service,
		Storage $storage,
	) {
		$this->cooldowns = new Cache($storage, 'tracking-cooldowns');
	}

	public function run(): ?array
	{
		if (!$this->checks->acquire()) {
			return null;
		}
		try {
			$deadline = microtime(true) + 17;
			$allowed = array_filter($this->registry->carriers(), fn($carrier) => (int) $this->cooldowns->load($carrier) <= time());
			$result = ['checked' => 0, 'failed' => 0, 'skipped' => 0];
			for ($i = 0; $i < 5 && microtime(true) + 1 < $deadline; $i++) {
				$check = $this->checks->next($allowed);
				if (!$check) {
					break;
				}
				try {
					$document = $this->registry->fetcher($check->carrier)->fetch($check->number, $deadline);
					$events = $this->registry->parser($check->carrier)->parse($document, $check->number);
					$applied = $this->service->apply($check, $document, $events);
					$result[$applied ? 'checked' : 'skipped']++;
				} catch (TrackingFailure $e) {
					if ($e->getMessage() === 'deadline') {
						break;
					}
					$delay = 900 * 2 ** min($check->failures, 6);
					if ($e->getMessage() === 'http_429') {
						$delay = max(60, ($e->retryAt ?? (time() + $delay)) - time());
						$this->cooldowns->save($check->carrier, time() + $delay);
						$allowed = array_diff($allowed, [$check->carrier]);
					}
					$this->checks->failed($check, $e->getMessage(), $delay);
					$result['failed']++;
				}
			}
			return $result;
		} finally {
			$this->checks->release();
		}
	}
}
