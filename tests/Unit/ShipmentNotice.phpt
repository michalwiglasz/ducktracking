<?php
declare(strict_types=1);

/** @dataProvider data/noticeKeys.php */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

[$from, $subject, $body, $previousKey] = Tester\Environment::loadData();
$notice = emailParser()->parse(message($from, $subject, $body));
Assert::notNull($notice);
Assert::same($previousKey, bin2hex($notice->eventKey('test')), 'Doplnění odesílatele zachová identitu již importovaného avíza.');
