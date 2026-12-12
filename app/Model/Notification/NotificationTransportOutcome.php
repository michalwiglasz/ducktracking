<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

enum NotificationTransportOutcome: string
{
	case Accepted = 'accepted';
	case ExpiredSubscription = 'expired_subscription';
	case TemporaryFailure = 'temporary_failure';
	case PermanentFailure = 'permanent_failure';
}
