<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use Nette\Application\Application;

ini_set('display_errors', '0');
require dirname(__DIR__) . '/vendor/autoload.php';

Bootstrap::boot()->getByType(Application::class)->run();
