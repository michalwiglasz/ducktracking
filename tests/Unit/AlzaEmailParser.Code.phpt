<?php
declare(strict_types=1);

/** @dataProvider data/alzaCodes.php */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

[$body, $expected] = Tester\Environment::loadData();
$parser = emailParser();
$alza = 'sluzebnicek@alza.cz';
$readySubject = 'Připraveno v AlzaBoxu / Obj. č. 000042';
$readyBody = 'Objednávka 000042 právě dorazila do AlzaBoxu. ';
$notice = $parser->parse(message($alza, $readySubject, $readyBody . $body));
Assert::notNull($notice);
Assert::same($expected, $notice->pickupCode);
