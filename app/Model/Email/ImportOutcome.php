<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

enum ImportOutcome
{
    case Created;
    case Updated;
    case AlreadyImported;
}
