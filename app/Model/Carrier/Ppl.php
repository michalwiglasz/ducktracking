<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Ppl extends Carrier
{
    public function __construct()
    {
        parent::__construct('ppl', 'PPL', ['www.ppl.cz'],
            'https://www.ppl.cz/vyhledat-zasilku?shipmentId=');
    }
}
