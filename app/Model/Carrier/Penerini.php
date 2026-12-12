<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Penerini extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('penerini', 'Penerini', ['www.penerini.cz', 'penerini.cz']);
	}
}
