<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

interface CarrierEmailParser
{
    /** Null denotes an unrecognized template or ambiguous shipment reference. */
    public function parse(EmailMessage $message): ?ShipmentNotice;
}
