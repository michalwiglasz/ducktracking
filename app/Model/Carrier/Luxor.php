<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Luxor extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('luxor', 'Luxor', ['www.luxor.cz', 'luxor.cz']);
	}
}
