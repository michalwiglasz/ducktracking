<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use Nette\Database\Row;

final readonly class Mailbox
{
	public function __construct(
		public int $id,
		public int $owner,
		public bool $enabled,
		public string $key,
		public string $nonce,
		public string $ciphertext,
		public ?int $uidValidity,
		public int $lastUid,
		public ?string $lastErrorCode,
	) {}


	public function deliveryId(int $validity, int $uid): string
	{
		return "$this->id/$validity/$uid";
	}


	public static function fromRow(Row $row): self
	{
		return new self(
			$row->id,
			$row->user_id,
			(bool) $row->enabled,
			$row->mailbox_key,
			$row->nonce,
			$row->ciphertext,
			$row->uidvalidity,
			$row->last_uid,
			$row->last_error_code,
		);
	}
}
