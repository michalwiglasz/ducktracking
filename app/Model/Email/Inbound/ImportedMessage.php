<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use Nette\Database\Row;

final readonly class ImportedMessage
{
	public function __construct(
		public string $source,
		public ?int $mailboxId,
		public ?int $shipmentId,
		public DeliveryOutcome $outcome,
		public \DateTimeImmutable $processedAt,
		public ?\DateTimeImmutable $receivedAt,
		public ?string $subject,
		public ?string $fromAddresses,
		public ?string $toAddresses,
	) {}


	public static function fromRow(Row $row): self
	{
		return new self(
			$row->source,
			$row->mailbox_id,
			$row->shipment_id,
			DeliveryOutcome::from($row->outcome),
			\DateTimeImmutable::createFromInterface($row->processed_at),
			$row->received_at ? \DateTimeImmutable::createFromInterface($row->received_at) : null,
			$row->subject,
			$row->from_addresses,
			$row->to_addresses,
		);
	}
}
