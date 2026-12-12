<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Nahrávání EML, připomínky a opakovaný rozvoz', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$events = $container->getByType(DuckTracking\Model\Shipment\ShipmentEventService::class);
	$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
	$fields = shipmentFields();
	$browser = new Browser($container);
	$browser->login($accounts);

	$makeEmail = static fn(string $subject, string $day) => "From: support@ppl.cz\r\nDate: $day Jun 2026 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "Odesílatel: Test Číslo zásilky: 0004567 PIN pro převzetí zásilky: 0042";
	$ready = $makeEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
	$other = $service->save($otherOwner, null, array_replace($fields, ['carrier' => 'ppl', 'tracking_number' => '0004567', 'tracking_url' => '']));
	Assert::true(str_contains($browser->upload($ready, site: 'cross-site')[0], '403'), 'Import ověřuje CSRF.');
	Assert::true(str_contains($browser->upload('Neznámá zpráva')[1], 'nepodařilo rozpoznat'), 'Odmítnutí neznámé šablony.');
	Assert::true(str_contains($browser->upload($ready, 'soubor.txt')[1], 'Vyberte jeden soubor'), 'Kontrola typu souboru.');
	[$status, $page] = $browser->upload($ready);
	Assert::true(str_contains($status, '303') && str_contains($page, 'Zásilka Test - 0004567 (PPL) byla přidána.'), 'Hláška po založení zásilky.');
	$lookup = $db->prepare('SELECT id FROM shipments WHERE user_id = ? AND tracking_key = ?');
	$lookup->execute([$owner, '0004567']);
	$imported = (int) $lookup->fetchColumn();
	Assert::true($codes->reveal($owner, $imported) === '0042' && $shipments->owned($otherOwner, $other)->status->value === 'registered',
		'PIN a oddělení importu mezi účty.');
	Assert::true(str_contains($browser->upload("X-Export: 2\r\n" . $ready)[1], 'Toto avízo už je u zásilky Test - 0004567 (PPL) uložené.') && count($events->history($owner, $imported)) === 1,
		'Opakované avízo se sloučí i po změně transportní hlavičky.');
	[, $page] = $browser->upload($makeEmail('Převzali jsme vaši zásilku', '8'));
	Assert::true(str_contains($page, 'Zásilka Test - 0004567 (PPL) byla aktualizována.'), 'Hláška po aktualizaci historie.');
	Assert::true($shipments->owned($owner, $imported)->status->value === 'ready_for_pickup' && count($events->history($owner, $imported)) === 2,
		'Starší avízo doplní jen historii.');
	$codes->save($owner, $imported, '0001');
	$browser->upload($makeEmail('Vaše zásilka na vás stále čeká ve výdejním místě', '10'));
	Assert::true(count($events->history($owner, $imported)) === 3 && $codes->reveal($owner, $imported) === '0001', 'Zachování ručního PINu.');
	$reminder = $makeEmail('Úložní doba vaší zásilky zítra skončí', '11') . ' nejpozději však do 12.06.2026 15:00';
	$browser->upload($reminder);
	$expiry = $db->prepare('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id = ?');
	$expiry->execute([$imported]);
	Assert::same('2026-06-12 13:00:00', $expiry->fetchColumn(), 'Připomínka upraví platnost uloženého PINu.');
	$attemptNumber = '0005678';
	$delivery = str_replace('0004567', $attemptNumber, $makeEmail('Vaši zásilku budeme dnes doručovat', '8'))
		. ' dnes vám budeme v čase 13:47 - 14:47 doručovat';
	$failure = str_replace(['0004567', '10:00:00'], [$attemptNumber, '10:00:38'], $makeEmail('Doručení Vaší zásilky se nezdařilo', '9'));
	$browser->upload($delivery);
	$lookup->execute([$owner, $attemptNumber]);
	$attemptId = (int) $lookup->fetchColumn();
	Assert::true($shipments->owned($owner, $attemptId)->deliveryWindowEnd !== null, 'Původní okno rozvozu.');
	$browser->upload($failure);
	$attempt = $shipments->owned($owner, $attemptId);
	Assert::true($attempt->status->value === 'in_transit' && $attempt->deliveryWindowEnd === null
		&& str_contains($browser->request()[1], 'Neúspěšný pokus o doručení'), 'Neúspěšný pokus je viditelný v přehledu a ukončí okno.');
	$forward = "From: test@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "----- Přeposlaná zpráva -----\nOd: support@ppl.cz\nDatum: út 9. 6. 2026 v 12:00\n"
		. "Předmět: Doručení Vaší zásilky se nezdařilo\n\n" . explode("\r\n\r\n", $failure, 2)[1];
	Assert::true(str_contains($browser->upload($forward)[0], '303') && count($events->history($owner, $attemptId)) === 2,
		'Originál a přeposlaná kopie s minutovou přesností odpovídají jedné události.');
	$browser->upload(str_replace('8 Jun', '10 Jun', $delivery));
	Assert::true($shipments->owned($owner, $attemptId)->deliveryWindowEnd !== null
		&& !str_contains($browser->request()[1], 'Neúspěšný pokus o doručení')
		&& str_contains($browser->request(null, '/shipments/' . $attemptId)[1], 'Neúspěšný pokus o doručení'),
		'Nový rozvoz obnoví okno a neúspěšný pokus zůstane v historii.');
});
