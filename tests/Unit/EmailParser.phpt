<?php
declare(strict_types=1);

/** @dataProvider data/notices.php */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

[$from, $subject, $body, $kind, $fields] = Tester\Environment::loadData();

test('Avízo odpovídá očekávanému druhu události a údajům zásilky', function () use ($from, $subject, $body, $kind, $fields): void {
	$parser = emailParser();
	$notice = $parser->parse(message($from, $subject, $body));
	Assert::same($kind, $notice?->eventKind, $subject);
	foreach ($fields as $field => $expected) {
		$actual = $notice->$field;
		Assert::same($expected, $actual instanceof DateTimeImmutable ? $actual->format('Y-m-d H:i') : $actual, "$subject ($field)");
	}
});

test('Stejná šablona z cizí domény nestačí', function () use ($from, $subject, $body): void {
	$parser = emailParser();
	Assert::null($parser->parse(message("$from.example.org", $subject, $body)), 'Cizí odesílatel');
});
