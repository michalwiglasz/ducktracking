<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DomainException;

final class WebPushSubscriptionConflict extends DomainException
{
	public function __construct()
	{
		parent::__construct('Odběr oznámení je už připojený k jinému zařízení nebo účtu.');
	}
}
