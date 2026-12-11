<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use Nette\Application\Application;

ini_set('display_errors', '0');
require dirname(__DIR__) . '/vendor/autoload.php';

$container = Bootstrap::boot();
$application = $container->getByType(Application::class);
if ($container->getParameter('debugMode')) {
	// Let Tracy handle server exceptions while Nette keeps its configured 4xx presenter.
	$application->errorPresenter = null;
}
$application->run();
