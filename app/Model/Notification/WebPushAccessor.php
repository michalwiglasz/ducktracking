<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Minishlink\WebPush\WebPush;

interface WebPushAccessor
{
	function get(): WebPush;
}
