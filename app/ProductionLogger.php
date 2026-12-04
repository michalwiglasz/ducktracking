<?php
declare(strict_types=1);

namespace DuckTracking;

use Tracy\Logger;

final class ProductionLogger extends Logger
{
    // Driver exceptions and HTML reports may contain submitted shipment data.
    public function log(mixed $message, string $level = self::INFO): ?string
    {
        if ($message instanceof \Throwable) {
            $message = sprintf('%s in %s:%d', $message::class, $message->getFile(), $message->getLine());
        }
        return parent::log($message, $level);
    }
}
