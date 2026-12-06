<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

final readonly class TrackingDocument
{
	public function __construct(public string $body, public string $type, public \DateTimeImmutable $observedAt) {}

	public function json(): array
	{
		$data = json_decode($this->body, true, 64);
		if ($this->type !== 'application/json' || !is_array($data) || array_is_list($data)) {
			throw new TrackingFailure('invalid_document');
		}
		return $data;
	}
}
