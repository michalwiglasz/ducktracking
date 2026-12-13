<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use Nette\Utils\Strings;

final class Alza extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('alza', 'Alza', ['www.alza.cz']);
	}

	public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
	{
		if ($provided !== null && $provided !== '') {
			return $provided;
		}
		if (Strings::match($orderReference ?? '', '/^[A-Za-z0-9][A-Za-z0-9-]*$/D') === null) {
			return null;
		}
		return 'https://www.alza.cz/my-account/order-details-' . rawurlencode($orderReference) . '.htm';
	}
}
