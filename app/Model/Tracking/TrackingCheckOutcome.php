<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

enum TrackingCheckOutcome: string
{
	case Checked = 'checked';
	case Failed = 'failed';
	case Skipped = 'skipped';
	case TimedOut = 'timed_out';
	case Busy = 'busy';
	case CoolingDown = 'cooling_down';
}
