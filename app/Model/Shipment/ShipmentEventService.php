<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

final class ShipmentEventService
{
	public function __construct(private ShipmentEventRepository $events) {}

	public function recordManualEvent(int $id, ShipmentStatus $status, ?string $kind = null): void
	{
		$this->events->record([
			'shipment_id' => $id, 'source' => 'manual', 'event_kind' => $kind ?? $status->value,
			'event_key' => random_bytes(32), 'occurred_at' => new \DateTimeImmutable, 'status' => $status->value,
		]);
	}

	public function history(int $owner, int $id): array
	{
		return $this->events->history($owner, $id);
	}

	public function containsEmail(int $id, string $key): bool
	{
		return $this->events->containsEmail($id, $key);
	}

	public function recordEmail(array $fields): void
	{
		$this->events->record(['source' => 'email'] + $fields);
	}
}
