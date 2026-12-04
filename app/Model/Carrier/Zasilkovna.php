<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Zasilkovna extends Carrier
{
    public function __construct()
    {
        parent::__construct('zasilkovna', 'Zásilkovna', ['tracking.packeta.com', 'tracking.zasilkovna.cz'],
            'https://tracking.packeta.com/');
    }
}
