<?php
declare(strict_types=1);

use Nette\Utils\Random;

require dirname(__DIR__) . '/vendor/autoload.php';

foreach (['imapCronToken', 'trackingCronToken', 'notificationsCronToken'] as $token) {
	echo $token, ": ", Random::generate(32), PHP_EOL;
}
