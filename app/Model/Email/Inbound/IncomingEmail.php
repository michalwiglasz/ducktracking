<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use InvalidArgumentException;

final readonly class IncomingEmail
{
	public function __construct(
		public int $owner,
		public string $source,
		public string $deliveryId,
		public ?string $verifiedForwarder,
		#[\SensitiveParameter] public string $eml,
	) {
		if ($owner < 1 || !preg_match('~^[a-z0-9][a-z0-9._-]{0,63}$~D', $source) || $deliveryId === '') {
			throw new InvalidArgumentException('Neplatná identita doručení.');
		}
	}
}
