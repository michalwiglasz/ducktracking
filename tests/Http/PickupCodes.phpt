<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Maskování, oprávnění a expirace výdejních kódů', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
	$browser = new Browser($container);
	$browser->login($accounts);

	$fields = pplShipmentFields();
	$shipmentId = $service->save($owner, null, $fields);
	$detail = '/shipments/' . $shipmentId;
	$service->save($otherOwner, null, $fields);
	$id = $service->save($owner, null, shipmentFields());
	$service->receive($owner, $id);

	$db->prepare('UPDATE shipment_pickup_credentials SET ciphertext=? WHERE shipment_id=?')->execute(['invalid-test-cipher', $shipmentId]);
	foreach (['/', $detail] as $path) {
		[$status, $masked] = $browser->request(null, $path);
		Assert::true(str_contains($status, '200') && str_contains($masked, 'data-mask="******"'), 'GET nepotřebuje dešifrovat PIN.');
	}
	$codes->save($owner, $shipmentId, '00  1234');
	[, $page] = $browser->request();
	Assert::true(str_contains($page, 'data-mask="**  ****"') && !str_contains($page,'00  1234'), 'Maska zachovává mezery.');
	[$status] = $browser->request(null, '/shipments/codes');
	Assert::contains('405', $status, 'Odkrytí vyžaduje POST.');
	[$status] = $browser->request([], '/shipments/codes', 'same-site');
	Assert::contains('403', $status, 'Odkrytí ověřuje CSRF.');
	$strictCookie = Nette\Http\Helpers::StrictCookieName;
	Assert::true(isset($browser->cookies[$strictCookie]) && str_contains($browser->request([], '/shipments/codes', null)[0], '200'),
		'Prohlížeč bez Fetch Metadata používá záložní cookie Nette.');
	unset($browser->cookies[$strictCookie]);
	Assert::true(str_contains($browser->request([], '/shipments/codes', null)[0], '403'), 'Bez hlavičky i záložní cookie se požadavek odmítne.');
	[, $json] = $browser->request([], '/shipments/codes');
	Assert::true(json_decode($json, true, flags: JSON_THROW_ON_ERROR) === [$shipmentId => '00  1234'], 'Jen aktivní PIN vlastníka.');
	[, $json] = $browser->request([], '/shipments/codes?shipmentId=' . $shipments->overview($otherOwner)[0]->id);
	Assert::true(json_decode($json, true) === [], 'Odkrytí cizí zásilky je prázdné.');
	$db->prepare('UPDATE shipment_pickup_credentials SET expires_at=UTC_TIMESTAMP() WHERE shipment_id=?')->execute([$shipmentId]);
	[, $json] = $browser->request([], '/shipments/codes');
	Assert::true(json_decode($json, true) === [] && !str_contains($browser->request()[1], 'data-mask="**  ****"'), 'Prošlý kód je nedostupný.');
});
