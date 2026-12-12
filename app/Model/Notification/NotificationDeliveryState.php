<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

enum NotificationDeliveryState: string
{
	case Pending = 'pending';
	case Sent = 'sent';
	case Failed = 'failed';
	case Expired = 'expired';
	case Disabled = 'disabled';


	public function isTerminal(): bool
	{
		return $this !== self::Pending;
	}
}
