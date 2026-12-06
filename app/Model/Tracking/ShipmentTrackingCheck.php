<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use Nette\Database\Row;

final readonly class ShipmentTrackingCheck
{
	public function __construct(
		public int $id,
		public int $owner,
		public string $carrier,
		public string $number,
		public int $revision,
		public int $failures,
		public ?string $snapshotHash,
	) {}

	public static function fromRow(Row $row): self
	{
		return new self($row->shipment_id, $row->user_id, $row->carrier, $row->tracking_key,
			$row->revision, $row->failures, $row->snapshot_hash);
	}
}
