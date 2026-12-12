<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

Tester\Environment::setup();
Tester\Environment::setupFunctions();
date_default_timezone_set('UTC');
