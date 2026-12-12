<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Zmeškané a blížící se termíny vyzvednutí', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$browser = new Browser($container);
	$browser->login($accounts);

	$fields = pplShipmentFields();
	$shipmentId = $service->save($owner, null, $fields);
	$detail = '/shipments/' . $shipmentId;

	$db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$shipmentId]);
	[, $overview] = $browser->request();
	Assert::true(str_contains($overview, 'bg-warning-subtle border-warning') && !str_contains($overview, 'bi-geo-alt-fill'), 'Zvýraznění zásilky k vyzvednutí bez ikony stavu.');
	$setDeadline = $db->prepare('UPDATE shipments SET pickup_until=? WHERE id=?');
	$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Prague'));
	$utc = new DateTimeZone('UTC');
	foreach ([
		[$now->modify('-2 days'), 'Zmeškané', 'Lhůta pro vyzvednutí uplynula'],
		[$now->modify('tomorrow midnight'), 'K vyzvednutí', '(zítra)'],
		[$now->modify('+3 days'), 'K vyzvednutí', '(za 3 dny)'],
	] as [$deadline, $heading, $expected]) {
		$setDeadline->execute([$deadline->setTimezone($utc)->format('Y-m-d H:i:s'), $shipmentId]);
		[, $overview] = $browser->request();
		$doc = new DOMDocument;
		$doc->loadHTML($overview, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($doc);
		$cards = $xpath->query("//section[h2='$heading']//article[.//button[@data-reference='001122']]");
		Assert::true($cards->length === 1 && str_contains($cards->item(0)->textContent, $expected), 'Sekce a lhůta: ' . $heading);
		if ($heading === 'Zmeškané') {
			Assert::true(!str_contains($cards->item(0)->textContent, '(za 3 dny)') && str_contains($browser->request(null, $detail)[1], $expected),
				'Prošlá lhůta je vidět i na detailu.');
			$shipment = $shipments->owned($owner, $shipmentId);
			$cutoff = DateTimeImmutable::createFromInterface($shipment->pickupUntil);
			Assert::true($shipment->hasMissedPickup($cutoff) && !$shipment->hasMissedPickup($cutoff->modify('-1 second')), 'Přesná hranice vyzvednutí.');
		}
	}
});
