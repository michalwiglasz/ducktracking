<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Nette\Database\Row;

final readonly class WebPushSubscription
{
	public function __construct(
		public int $id,
		public int $owner,
		public string $browserKey,
		public string $subscriptionKey,
		public string $nonce,
		public string $ciphertext,
		public int $keyVersion,
	) {
	}


	public static function fromRow(Row $row): self
	{
		return new self(
			(int) $row->id,
			(int) $row->user_id,
			$row->browser_key,
			$row->subscription_key,
			$row->nonce,
			$row->ciphertext,
			(int) $row->key_version,
		);
	}
}
