<?php
declare(strict_types=1);

use DuckTracking\Model\Email\Forward\EmailForwardParser;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$forward = "Poznámka\n\nAnfang der weitergeleiteten Nachricht:\n"
	. "Von: Paket <parcel@example.org>\nBetreff: Versand\nDatum: 12. April 2026\n"
	. "An: Kunde <owner@example.org>\nKopie: Archiv <archive@example.org>\n\nInhalt";

test('Německé přeposílací hlavičky', function () use ($forward): void {
	$parser = new EmailForwardParser;
	$result = $parser->read($forward, 'WG: Versand');
	$email = $result['email'];
	Assert::true($result['forwarded']);
	Assert::same('Poznámka', $result['message']);
	Assert::same('Versand', $email['subject']);
	Assert::same('parcel@example.org', $email['from']['address']);
	Assert::same('owner@example.org', $email['to'][0]['address']);
	Assert::same('archive@example.org', $email['cc'][0]['address']);
	Assert::same('12. April 2026', $email['date']);
	Assert::same('Inhalt', $email['body']);
});

test('Běžný předmět', function () use ($forward): void {
	$parser = new EmailForwardParser;
	Assert::false($parser->read($forward, 'Versand')['forwarded']);
});
