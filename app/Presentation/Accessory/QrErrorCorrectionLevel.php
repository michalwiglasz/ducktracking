<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Accessory;

enum QrErrorCorrectionLevel: string
{
	case M = 'M';
	case L = 'L';
	case Q = 'Q';
	case H = 'H';
}
