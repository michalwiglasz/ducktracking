<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DomainException;
use Nette\Caching\{Cache, Storage};

final class TrackingRunner
{
	private const TimeBudget = 17;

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
			$deadline = $this->deadline();
			$result = ['checked' => 0, 'failed' => 0, 'skipped' => 0];
			for ($i = 0; $i < 5 && microtime(true) + 1 < $deadline; $i++) {
				$allowed = array_filter($this->registry->carriers(), fn(string $carrier) => !$this->isCoolingDown($carrier));
				$check = $this->checks->next($allowed);
				if (!$check) {
					break;
				}
				$outcome = $this->check($check, $deadline);
				if ($outcome === TrackingCheckOutcome::TimedOut) {
					break;
				}
				$result[$outcome->value]++;
			}
			return $result;
		} finally {
			$this->checks->release();
		}
	}

	public function checkShipment(int $owner, int $id): TrackingCheckOutcome
	{
		if (!$this->checks->acquire()) {
			return TrackingCheckOutcome::Busy;
		}
		try {
			$check = $this->checks->owned($owner, $id) ?? throw new DomainException('Zásilka ke kontrole nebyla nalezena.');
			if ($this->isCoolingDown($check->carrier)) {
				return TrackingCheckOutcome::CoolingDown;
			}
			return $this->check($check, $this->deadline());
		} finally {
			$this->checks->release();
		}
	}

	private function check(ShipmentTrackingCheck $check, float $deadline): TrackingCheckOutcome
	{
		try {
			$document = $this->registry->fetcher($check->carrier)->fetch($check->number, $deadline);
			$events = $this->registry->parser($check->carrier)->parse($document, $check->number);
			return $this->service->apply($check, $document, $events)
				? TrackingCheckOutcome::Checked : TrackingCheckOutcome::Skipped;
		} catch (TrackingFailure $e) {
			if ($e->getMessage() === 'deadline') {
				return TrackingCheckOutcome::TimedOut;
			}
			$delay = 900 * 2 ** min($check->failures, 6);
			if ($e->getMessage() === 'http_429') {
				$delay = max(60, ($e->retryAt ?? (time() + $delay)) - time());
				$this->cooldowns->save($check->carrier, time() + $delay);
			}
			$this->checks->failed($check, $e->getMessage(), $delay);
			return TrackingCheckOutcome::Failed;
		}
	}

	private function isCoolingDown(string $carrier): bool
	{
		return (int) $this->cooldowns->load($carrier) > time();
	}

	private function deadline(): float
	{
		$now = microtime(true);
		$limit = (int) ini_get('max_execution_time');
		$started = min($now, (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $now));
		return $limit > 0 ? min($now + self::TimeBudget, $started + $limit - 2) : $now + self::TimeBudget;
	}
}
