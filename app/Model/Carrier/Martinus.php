<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Martinus extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('martinus', 'Martinus', ['www.martinus.cz'],
			'https://www.martinus.cz/my/orders/');
	}

	public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
	{
		return parent::trackingUrl($provided, $orderReference ?: $number);
	}
}
