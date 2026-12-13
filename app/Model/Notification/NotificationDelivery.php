<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DateTimeImmutable;
use DateTimeInterface;
use Nette\Database\Row;

final readonly class NotificationDelivery
{
	public function __construct(
		public int $id,
		public int $owner,
		public int $shipmentId,
		public int $subscriptionId,
		public NotificationKind $kind,
		public int $attempts,
		public DateTimeImmutable $expiresAt,
		public string $leaseToken,
		public bool $isTest = false,
	) {}


	public static function fromRow(Row $row): self
	{
		return new self(
			(int) $row->id,
			(int) $row->user_id,
			(int) $row->shipment_id,
			(int) $row->subscription_id,
			NotificationKind::from($row->kind),
			(int) $row->attempts,
			self::toImmutable($row->expires_at),
			$row->lease_token,
			$row->test_run_id !== '',
		);
	}


	private static function toImmutable(DateTimeInterface $value): DateTimeImmutable
	{
		return $value instanceof DateTimeImmutable ? $value : DateTimeImmutable::createFromInterface($value);
	}
}
