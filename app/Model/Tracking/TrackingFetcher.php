<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

interface TrackingFetcher
{
	public function carrier(): string;
	public function fetch(string $number, float $deadline): TrackingDocument;
}
