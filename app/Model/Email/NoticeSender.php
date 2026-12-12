<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DuckTracking\Model\Carrier\Carrier;

final readonly class NoticeSender
{
	public function __construct(
		public Carrier $carrier,
		public string $address,
	) {}
}
