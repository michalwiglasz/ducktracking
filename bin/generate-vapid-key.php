<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

foreach (Minishlink\WebPush\VAPID::createVapidKeys() as $name => $key) {
	echo 'webPushVapid', ucfirst($name), ": ", $key, PHP_EOL;
}
