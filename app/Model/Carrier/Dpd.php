<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Dpd extends Carrier
{
	public function __construct()
	{
		parent::__construct('dpd', 'DPD', ['www.dpdgroup.com', 'www.dpd.com', 'tracking.dpd.de', 'my.dpd.cz'],
			'https://www.dpdgroup.com/cz/mydpd/my-parcels/incoming?parcelNumber=');
	}
}
