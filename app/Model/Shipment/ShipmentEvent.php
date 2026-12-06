<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DateTimeInterface;
use Nette\Database\Row;

final readonly class ShipmentEvent
{
	public function __construct(
		public string $kind,
		public string $source,
		public ?ShipmentStatus $status,
		public DateTimeInterface $eventAt,
		public ?DateTimeInterface $estimatedDeliveryAt,
		public ?DateTimeInterface $deliveryWindowStart,
		public ?DateTimeInterface $deliveryWindowEnd,
		public ?DateTimeInterface $pickupUntil,
		public ?string $location,
	) {}


	public static function fromRow(Row $row): self
	{
		return new self($row->event_kind, $row->source, $row->status === null ? null : ShipmentStatus::from($row->status),
			$row->event_at, $row->estimated_delivery_at, $row->delivery_window_start_at, $row->delivery_window_end_at,
			$row->pickup_until, $row->location);
	}
	public function sourceLabel(): string
	{
		return match ($this->source) {
			'manual' => 'Ručně',
			'tracking' => 'Web dopravce',
			default => 'E-mail',
		};
	}
}
