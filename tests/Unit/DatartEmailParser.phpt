<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';
require __DIR__ . '/../Support/datart.php';

final class DatartEmailParserTest extends Tester\TestCase
{
	public function testQuickPickupConfirmation(): void
	{
		$raw = str_replace('text/plain', 'text/html', datartEmail('confirmation', 'RYCHL ART - vyzvednutí do 30 minut'));
		$raw .= ' <a href="https://www.datart.cz/zakaznicka-sekce/detail-objednavky?orderId=test-ref&amp;utm_source=email">Detail objednávky</a>';
		$notice = emailParser()->parse($raw);

		Assert::same('datart', $notice?->carrier);
		Assert::null($notice->sender);
		Assert::same('000042', $notice->orderReference);
		Assert::same('Brno - Test - DATART', $notice->pickupName);
		Assert::same('preparing', $notice->status?->value);
		Assert::same('2027-01-02 08:30', $notice->estimatedDeliveryAt?->format('Y-m-d H:i'));
		Assert::same('Nabíječka (+ 1 další)', $notice->label);
		Assert::same('https://www.datart.cz/zakaznicka-sekce/detail-objednavky?orderId=test-ref', $notice->trackingUrl);
	}

	public function testPickupCodeAndDeadline(): void
	{
		$notice = emailParser()->parse(datartEmail('ready'));
		Assert::same('ready_for_pickup', $notice?->status?->value);
		Assert::same('0042', $notice->pickupCode);
		Assert::same('Testovací 1 602 00 Brno', $notice->pickupAddress);
		Assert::same('2027-01-06 22:59:59', $notice->pickupUntil?->format('Y-m-d H:i:s'));
	}

	public function testDuplicateProductTableCountsEachProductOnce(): void
	{
		$eml = datartEmail('ready');
		$start = strpos($eml, 'Název produktu Počet kusů Cena');
		$notice = emailParser()->parse($eml . ' ' . substr($eml, $start));

		Assert::same('Nabíječka (+ 1 další)', $notice?->label);
	}

	public function testMalformedHtmlCommentsDoNotHideProducts(): void
	{
		$eml = str_replace(
			['text/plain', 'skladem 2 ks', 'skladem 1 ks'],
			['text/html', 'skladem <!-Skladem REZ--> 2 ks', 'skladem <!-Skladem REZ--> 1 ks'],
			datartEmail('confirmation'),
		);
		$notice = emailParser()->parse($eml);

		Assert::same('Nabíječka (+ 1 další)', $notice?->label);
	}

	/** @dataProvider rejectedEmails */
	public function testOutsidePickupScope(string $email): void
	{
		Assert::null(emailParser()->parse($email));
	}

	protected function rejectedEmails(): array
	{
		return [
			'carrier-confirmation' => [datartEmail('confirmation', 'PPL Parcelshop')],
			'carrier-payment' => [datartEmail('payment', 'Doprava na adresu')],
			'carrier-invoice' => [datartEmail('invoice', 'Zásilkovna')],
			'no-store' => [str_replace('Brno - Test - DATART', 'Z-BOX Test', datartEmail('ready'))],
			'conflicting-order' => [str_replace('objednávka číslo 000042', 'objednávka číslo 000043', datartEmail('ready'))],
			'wrong-sender' => [str_replace('noreply@datart.cz', 'noreply@datart.cz.example.org', datartEmail('ready'))],
		];
	}
}

(new DatartEmailParserTest)->run();
