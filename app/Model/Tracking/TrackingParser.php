<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

interface TrackingParser
{
	public function carrier(): string;

	/** @return non-empty-list<TrackingObservation> In chronological order, current observation last. */
	public function parse(TrackingDocument $document, string $number): array;
}
