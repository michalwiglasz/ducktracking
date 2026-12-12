<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Zachování popisku, PINu a oddělení částí objednávky', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$events = $container->getByType(DuckTracking\Model\Shipment\ShipmentEventService::class);
	$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
	$fields = shipmentFields();
	$browser = new Browser($container);
	$browser->login($accounts);

	$orderMail = static fn(string $subject, string $body, int $day) => "From: sluzebnicek@alza.cz\r\nDate: $day Jan 2027 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
		. "<p>Objednávka 000456 Doprava - AlzaBox</p>$body";
	$products = '<a href="https://www.alza.cz/kod/TEST1">Testovací výrobek</a> <a href="https://www.alza.cz/kod/TEST2">Další výrobek</a>';
	$newOrder = $orderMail('Už to chystáme. / Obj. č. 000456', $products, 1);
	Assert::true(str_contains($browser->upload($newOrder)[0], '303'), 'Import objednávky Alzy.');
	$orderLookup = $db->prepare('SELECT id FROM shipments WHERE user_id=? AND order_reference=?');
	$orderLookup->execute([$owner, '000456']);
	$orderId = (int) $orderLookup->fetchColumn();
	$order = $shipments->owned($owner, $orderId);
	Assert::true($order->sender === 'Alza.cz' && $order->label === 'Testovací výrobek (+ 1 další)' && $order->trackingNumber === null, 'Popisek Alzy při dvou výrobcích bez cen.');
	$db->prepare('UPDATE shipments SET sender=NULL WHERE user_id=? AND id=?')->execute([$owner, $orderId]);
	$browser->upload($newOrder);
	Assert::true(count($events->history($owner, $orderId)) === 1 && $shipments->owned($owner, $orderId)->sender === 'Alza.cz', 'Opakované avízo doplní odesílatele bez další události.');
	$service->save($owner, $orderId, array_replace($fields, ['order_reference'=>'000456', 'label'=>'Moje poznámka', 'sender'=>'Vlastní název', 'pin'=>'']));
	$delay = $orderMail('Informace o zpoždění objednávky č. 000456', "Předpokládaný termín doručení je nejpozději 3.1. 18:00 $products", 2);
	$browser->upload($delay);
	$order = $shipments->owned($owner, $orderId);
	Assert::true($order->sender === 'Vlastní název' && $order->label === 'Moje poznámka' && $order->status->value === 'preparing' && $order->estimatedDeliveryAt->format('H:i') === '17:00', 'Zpoždění zachová popisek a fázi.');
	$readyOrder = $orderMail('Připraveno v AlzaBoxu / Obj. č. 000456',
		'<p>Kód pro vyzvednutí:</p><b>001&nbsp;234</b><p>K vyzvednutí do: 3. 1. 2099 18:00</p>', 3);
	Assert::true(str_contains($browser->upload($readyOrder)[0], '303') && $codes->reveal($owner, $orderId) === '001234'
		&& $shipments->owned($owner, $orderId)->pickupUntil?->format('Y-m-d H:i') === '2099-01-03 17:00',
		'HTML výzva Alzy uloží PIN s úvodními nulami i lhůtu.');
	$browser->upload($readyOrder);
	Assert::true(count($events->history($owner, $orderId)) === 3 && $codes->reveal($owner, $orderId) === '001234',
		'Opakovaná výzva Alzy zachová PIN a historii.');
	$service->save($owner, null, array_replace($fields, ['order_reference'=>'000456', 'tracking_number'=>'SPLIT', 'pin'=>'']));
	Assert::true(str_contains($browser->upload($delay)[1], 'více zásilek'), 'Nejednoznačná rozdělená objednávka.');
});
