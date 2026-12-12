<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Přihlášení, formuláře, přidání a úprava zásilky', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$fields = shipmentFields();
	$browser = new Browser($container);

	$id = $service->save($owner, null, $fields);
	$service->receive($owner, $id);
	$service->save($otherOwner, null, $fields);
	[$status, $page] = $browser->request(null, '/login');
	Assert::notContains('name="csrf"', $page, 'Přihlášení nevyžaduje token.');
	[$status] = $browser->request(['_do' => 'login-submit'], '/login', 'cross-site');
	Assert::contains('403', $status, 'CSRF neodmítnuto: ' . $status);
	$browser->login($accounts);
	[$importStatus, $importPage] = $browser->request(null, '/shipments/import');
	Assert::true(str_contains($importStatus, '200') && str_contains($importPage, 'type="file"'), 'GET zobrazí formulář importu.');
	[, $page] = $browser->request();
	Assert::true(str_contains($page, 'Moje zásilky') && str_contains($page, 'data-reference="TEST-01"'), 'Přehled přes HTTP selhal.');
	Assert::true(str_contains($page, 'pull-refresh.js') && str_contains($page, 'id="pull-refresh"') && str_contains($page, 'theme.js'), 'Načtení gesta a motivu na přehledu.');
	Assert::notContains('id="frm-shipment"', $page, 'Formulář patří na samostatnou stránku.');
	[$status, $addPage] = $browser->request(null, '/shipments/add');
	Assert::true(!str_contains($addPage, 'pull-refresh.js') && str_contains($addPage, 'theme.js'), 'Gesto patří pouze na přehled.');
	foreach (['form-label', 'form-select', 'form-control', 'btn btn-primary'] as $class) {
		Assert::contains($class, $addPage, 'Bootstrap vykreslení formuláře: ' . $class);
	}
	Assert::true(str_contains($status, '200') && str_contains($addPage, 'Povinné kromě objednávek Alzy, IKEA, Martinusu a Vaše-krmivo.cz'), 'Označení povinných polí.');
	[$status] = $browser->request(array_replace($fields, [
		'_do' => 'shipment-submit', 'submit' => 'Přidat zásilku', 'carrier' => 'ppl',
		'tracking_number' => '001122', 'order_reference' => '', 'tracking_url' => '', 'label' => 'Balík z formuláře',
	]), '/shipments/add');
	Assert::contains('303', $status, 'Vložení přes web selhalo.');
	[, $page] = $browser->request();
	Assert::true(str_contains($page, 'data-bs-toggle="dropdown"') && !str_contains($page, '001234') && str_contains($page, 'data-mask="******"') && str_contains($page, 'data-bs-toggle="modal"'), 'PIN a potvrzovací modal v přehledu.');
	$active = $shipments->overview($owner)[0];
	$db->prepare("UPDATE shipments SET pickup_name='Testovací box', pickup_address='Ukázková 12', estimated_delivery_at='2026-01-02 12:00:00' WHERE id=?")->execute([$active->id]);
	[, $page] = $browser->request();
	Assert::contains('Testovací box, Ukázková 12', $page, 'Místo doručení na kartě zásilky.');
	Assert::notContains('Odhad doručení:', $page, 'Termíny zůstávají na detailu.');
	$detail = '/shipments/' . $active->id;
	$trackingLink = 'href="https://www.ppl.cz/vyhledat-zasilku?shipmentId=001122" target="_blank"';
	Assert::true(str_contains($page, $detail) && str_contains($page, 'data-reference="001122"') && str_contains($page, 'Alza') && str_contains($page, $trackingLink), 'Proklik na detail a odesílatel.');
	[$status, $page] = $browser->request(null, $detail);
	Assert::contains($trackingLink, $page, 'Sledování z detailu se otevře v nové kartě.');
	Assert::true(str_contains($status, '200') && str_contains($page, 'Historie zásilky') && str_contains($page, 'Ručně') && str_contains($page, '2. 1. 2026 13:00'), 'Historie na detailu.');
	$edit = $detail . '/edit';
	$receive = $detail . '/receive';
	$reveal = $detail . '/code';
	Assert::true(str_contains($page, $edit) && str_contains($page, $receive) && str_contains($page, '/shipments/codes') && !str_contains($page, '001234'), 'Akce detailu.');
	[, $codePage] = $browser->request(null, $reveal);
	Assert::notContains('001234', $codePage, 'Přímé otevření stránky nezveřejní PIN.');
	$foreign = '/shipments/' . $shipments->overview($otherOwner)[0]->id;
	foreach ([$foreign, $foreign . '/edit', $foreign . '/code'] as $url) {
		[$status] = $browser->request(null, $url);
		Assert::contains('404', $status, 'Izolace vlastníka na stránce ' . $url);
	}
	[, $page] = $browser->request(null, $edit);
	Assert::contains('value="001122"', $page, 'Předvyplnění úpravy zásilky.');
	[$status] = $browser->request(array_replace($fields, [
		'_do' => 'shipment-submit', 'carrier' => 'ppl', 'tracking_number' => '001122',
		'order_reference' => '', 'tracking_url' => '', 'pin' => '', 'label' => 'Upraveno z formuláře',
	]), $edit);
	Assert::true(str_contains($status, '303') && $shipments->owned($owner, $active->id)->label === 'Upraveno z formuláře',
		'Úprava přes presenter musí zachovat identitu zásilky.');
	[$status] = $browser->request(null, $receive);
	Assert::contains('405', $status, 'Převzetí přes GET musí být odmítnuto.');
	[$status, $importPage] = $browser->request(null, '/shipments/import');
	Assert::true(str_contains($status, '200') && str_contains($importPage, 'multipart/form-data')
		&& str_contains($importPage, 'type="file"') && str_contains($page, '/email-import.js'), 'Formulář importu a přetažení na přehled.');
	[$status] = $browser->request([], '/logout');
	Assert::contains('303', $status, 'Odhlášení přes presenter.');
	[$status, $page] = $browser->request();
	Assert::true(!str_contains($page, 'Moje zásilky') && str_contains($status, '302'), 'Po odhlášení je přehled soukromý.');
});
