<?php
declare(strict_types=1);

/** @dataProvider data/rejected.php */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

[$from, $subject, $body] = Tester\Environment::loadData();
Assert::null(emailParser()->parse(message($from, $subject, $body)), $subject);
