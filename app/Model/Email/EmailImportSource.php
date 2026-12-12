<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

enum EmailImportSource
{
	case Manual;
	case Imap;
}
