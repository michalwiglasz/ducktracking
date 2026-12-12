<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Datart extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('datart', 'DATART', ['www.datart.cz', 'datart.cz']);
	}
}
