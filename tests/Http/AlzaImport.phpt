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
		Assert::same('Alza.cz', $order->sender);
		Assert::same('Testovací výrobek (+ 1 další)', $order->label);
		Assert::null($order->trackingNumber);
		$this->db->prepare('UPDATE shipments SET sender=NULL WHERE user_id=? AND id=?')->execute([$this->owner, $this->orderId]);
		$this->browser->upload($this->newOrder);
		Assert::count(1, $this->events->history($this->owner, $this->orderId));
		Assert::same('Alza.cz', $this->shipments->owned($this->owner, $this->orderId)->sender);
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


	private function orderMail(string $subject, string $body, int $day): string
	{
		return "From: sluzebnicek@alza.cz\r\nDate: $day Jan 2027 10:00:00 +0000\r\n"
			. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
			. "<p>Objednávka 000456 Doprava - AlzaBox</p>$body";
	}
}

(new AlzaImportTest)->run();
