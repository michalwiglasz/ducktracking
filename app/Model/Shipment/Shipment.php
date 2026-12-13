<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DateTimeInterface;
use DuckTracking\Model\Carrier\Carrier;
use Nette\Database\Row;

final readonly class Shipment
{
	public function __construct(
		public int $id,
		public Carrier $carrier,
		public ShipmentStatus $status,
		public ?string $trackingNumber,
		public ?string $orderReference,
		public ?string $label,
		public ?string $sender,
		public ?string $trackingUrl,
		public ?string $pickupName,
		public ?string $pickupAddress,
		public ?DateTimeInterface $pickupUntil,
		public ?DateTimeInterface $estimatedDeliveryAt,
		public ?DateTimeInterface $deliveryWindowStart,
		public ?DateTimeInterface $deliveryWindowEnd,
		public ?DateTimeInterface $lastNoticeAt,
		public ?string $statusBeforeDelivery,
		public ?string $currentNotice,
		public ?string $codeMask,
	) {}


	public static function fromRow(Row $row, Carrier $carrier): self
	{
		return new self($row->id, $carrier, ShipmentStatus::from($row->status), $row->tracking_number,
			$row->order_reference, $row->label, $row->sender, $row->tracking_url, $row->pickup_name,
			$row->pickup_address, $row->pickup_until, $row->estimated_delivery_at, $row->delivery_window_start_at,
			$row->delivery_window_end_at, $row->last_notice_at, $row->status_before_delivery, $row->current_notice ?? null,
			$row->code_mask ?? null);
	}


	public function hasMissedPickup(DateTimeInterface $now): bool
	{
		return $this->status === ShipmentStatus::ReadyForPickup
			&& $this->pickupUntil !== null
			&& $this->pickupUntil <= $now;
	}


	public function getTrackingUrl(): ?string
	{
		return $this->carrier->trackingUrl($this->trackingUrl, $this->trackingNumber, $this->orderReference);
	}


	public function getReference(): string
	{
		return $this->trackingNumber ?? $this->orderReference;
	}


	public function getDescription(): string
	{
		if ($this->sender && $this->label) {
			return "$this->sender · $this->label";
		}
		return $this->sender ?: $this->label ?: $this->carrier->label;
	}


	public function getSubtitle(): ?string
	{
		return $this->sender || $this->label ? $this->carrier->label : null;
	}


	public function getDeliveryPlace(): string
	{
		return implode(', ', array_unique(array_filter([$this->pickupName, $this->pickupAddress])));
	}


	public function getPickupPlace(): ?string
	{
		// Import also stores home delivery addresses in pickupAddress.
		return $this->pickupName || $this->pickupUntil !== null || $this->status === ShipmentStatus::ReadyForPickup
			|| $this->carrier::UsesPickupWindow
			? ($this->pickupAddress ?: $this->pickupName ?: null)
			: null;
	}


	public function getFormDefaults(): array
	{
		$reference = $this->editableReferenceField() === 'order_reference' ? $this->orderReference : $this->trackingNumber;
		return ['carrier' => $this->carrier->code, 'reference' => $reference, 'label' => $this->label, 'sender' => $this->sender,
			'tracking_url' => $this->trackingUrl];
	}

	public function editableReferenceField(): string
	{
		if ($this->orderReference === null) {
			return 'tracking_number';
		}
		if ($this->trackingNumber === null) {
			return 'order_reference';
		}
		return $this->carrier->manualReferenceField();
	}

	public function hasCode(): bool
	{
		return $this->codeMask !== null && $this->codeMask !== '';
	}
}
