<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

interface EmailDecoder
{
    public function decode(string $eml): ?EmailMessage;
}
