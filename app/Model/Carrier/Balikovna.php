<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Balikovna extends Carrier
{
    public function __construct()
    {
        parent::__construct('balikovna', 'Balíkovna', ['www.balikovna.cz'],
            'https://www.balikovna.cz/cs/sledovat-balik/balik/');
    }
}
