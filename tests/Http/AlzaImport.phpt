<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class AlzaImportTest extends HttpTestCase
{
	private string $products;
	private string $newOrder;
	private int $orderId;


	protected function setUp(): void
	{
		parent::setUp();
		$this->browser->login($this->accounts);
		$this->products = '<a href="https://www.alza.cz/kod/TEST1">Testovací výrobek</a> <a href="https://www.alza.cz/kod/TEST2">Další výrobek</a>';
		$this->newOrder = $this->orderMail('Už to chystáme. / Obj. č. 000456', $this->products, 1);
		Assert::same(303, $this->browser->upload($this->newOrder)[0], 'Import objednávky Alzy.');
		$orderLookup = $this->db->prepare('SELECT id FROM shipments WHERE user_id=? AND order_reference=?');
		$orderLookup->execute([$this->owner, '000456']);
		$this->orderId = (int) $orderLookup->fetchColumn();
	}


	public function testOrderAndDuplicate(): void
	{
		$order = $this->shipments->owned($this->owner, $this->orderId);
		Assert::null($order->sender);
		Assert::same('Testovací výrobek (+ 1 další)', $order->label);
		Assert::null($order->trackingNumber);
		$this->browser->upload($this->newOrder);
		Assert::count(1, $this->events->history($this->owner, $this->orderId));
		Assert::null($this->shipments->owned($this->owner, $this->orderId)->sender);
	}


	public function testDelayPreservesEdits(): void
	{
		$this->service->save($this->owner, $this->orderId, array_replace(shipmentFields(), ['order_reference' => '000456', 'label' => 'Moje poznámka', 'sender' => 'Vlastní název', 'pin' => '']));
		$delay = $this->orderMail('Informace o zpoždění objednávky č. 000456', "Předpokládaný termín doručení je nejpozději 3.1. 18:00 $this->products", 2);
		$this->browser->upload($delay);
		$order = $this->shipments->owned($this->owner, $this->orderId);
		Assert::same('Vlastní název', $order->sender);
		Assert::same('Moje poznámka', $order->label);
		Assert::same('preparing', $order->status->value);
		Assert::same('17:00', $order->estimatedDeliveryAt->format('H:i'));
	}


	public function testRepeatedPickupNotice(): void
	{
		$delay = $this->orderMail('Informace o zpoždění objednávky č. 000456', "Předpokládaný termín doručení je nejpozději 3.1. 18:00 $this->products", 2);
		$this->browser->upload($delay);
		$readyOrder = $this->orderMail('Připraveno v AlzaBoxu / Obj. č. 000456',
			'<p>Kód pro vyzvednutí:</p><b>001&nbsp;234</b><p>K vyzvednutí do: 3. 1. 2099 18:00</p>', 3);
		Assert::same(303, $this->browser->upload($readyOrder)[0]);
		Assert::same('001234', $this->codes->reveal($this->owner, $this->orderId));
		Assert::same('2099-01-03 17:00', $this->shipments->owned($this->owner, $this->orderId)->pickupUntil?->format('Y-m-d H:i'));
		$this->browser->upload($readyOrder);
		Assert::count(3, $this->events->history($this->owner, $this->orderId));
		Assert::same('001234', $this->codes->reveal($this->owner, $this->orderId));
	}


	public function testAmbiguousOrder(): void
	{
		$delay = $this->orderMail('Informace o zpoždění objednávky č. 000456', "Předpokládaný termín doručení je nejpozději 3.1. 18:00 $this->products", 2);
		$this->service->save($this->owner, null, array_replace(shipmentFields(), ['order_reference' => '000456', 'tracking_number' => 'SPLIT', 'pin' => '']));
		Assert::contains('více zásilek', $this->browser->upload($delay)[1], 'Nejednoznačná rozdělená objednávka.');
	}


	public function testCancellationClosesExistingAlzaOrder(): void
	{
		$ready = $this->orderMail('Připraveno v AlzaBoxu / Obj. č. 000456',
			'<p>Kód pro vyzvednutí:</p><b>001234</b><p>K vyzvednutí do: 3. 1. 2099 18:00</p>', 2);
		$this->browser->upload($ready);
		Assert::same('001234', $this->codes->reveal($this->owner, $this->orderId));

		$cancellation = $this->orderMail('Zrušení objednávky 000456',
			'<p>000456 Potvrzujeme zrušení objednávky</p><p>Dobrý den, potvrzujeme, že je objednávka zrušena.</p>', 3);
		Assert::same(303, $this->browser->upload($cancellation)[0]);
		Assert::same('cancelled', $this->shipments->owned($this->owner, $this->orderId)->status->value);
		Assert::null($this->shipments->owned($this->owner, $this->orderId)->codeMask);
		Assert::contains('Toto avízo už je', $this->browser->upload($cancellation)[1]);
		Assert::count(3, $this->events->history($this->owner, $this->orderId));
	}


	public function testCancellationWithoutAnOwnedOrderIsIgnored(): void
	{
		$other = $this->service->save($this->otherOwner, null, array_replace(shipmentFields(), ['order_reference' => '000457']));
		$cancellation = $this->orderMail('Objednávka 000457 byla zrušena', 'Objednávka 000457 byla zrušena.', 3, '000457');

		[$status, $page] = $this->browser->upload($cancellation);
		Assert::same(303, $status);
		Assert::contains('Storno Alzy přeskočeno', $page);
		Assert::same('registered', $this->shipments->owned($this->otherOwner, $other)->status->value);
		$query = $this->db->prepare('SELECT COUNT(*) FROM shipments WHERE user_id=? AND order_reference=?');
		$query->execute([$this->owner, '000457']);
		Assert::same(0, (int) $query->fetchColumn());
	}


	public function testCancellationNeedsUniqueExistingOrder(): void
	{
		$cancellation = $this->orderMail('Objednávka 000456 byla zrušena', 'Objednávka 000456 byla zrušena, jelikož nebyla vyzvednuta v termínu.', 3);
		$this->service->save($this->owner, null, array_replace(shipmentFields(), ['order_reference' => '000456', 'tracking_number' => 'TEST-SPLIT']));
		Assert::contains('více zásilek', $this->browser->upload($cancellation)[1]);
	}


	private function orderMail(string $subject, string $body, int $day, string $order = '000456'): string
	{
		return "From: sluzebnicek@alza.cz\r\nDate: $day Jan 2027 10:00:00 +0000\r\n"
			. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
			. "<p>Objednávka $order Doprava - AlzaBox</p>$body";
	}
}

(new AlzaImportTest)->run();
