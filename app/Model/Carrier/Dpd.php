<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Dpd extends Carrier
{
    public function __construct()
    {
        parent::__construct('dpd', 'DPD', ['www.dpd.com', 'tracking.dpd.de', 'my.dpd.cz'],
            'https://tracking.dpd.de/status/cs_CZ/parcel/');
    }
}
