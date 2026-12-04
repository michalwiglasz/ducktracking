<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Gls extends Carrier
{
    public function __construct()
    {
        parent::__construct('gls', 'GLS', ['gls-group.eu', 'gls-group.com']);
    }
}
