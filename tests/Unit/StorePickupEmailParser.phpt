<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';
require __DIR__ . '/../Support/store-pickups.php';

final class StorePickupEmailParserTest extends Tester\TestCase
{
	public function testLuxorConfirmation(): void
	{
		$notice = emailParser()->parse(luxorPickupEmail());
		Assert::same('preparing', $notice?->status->value);
		Assert::same('000042', $notice->orderReference);
		Assert::same('Luxor', $notice->sender);
		Assert::same('Knihkupectví Luxor, Testovací centrum', $notice->pickupName);
		Assert::same('2027-01-03 22:59:59', $notice->estimatedDeliveryAt?->format('Y-m-d H:i:s'));
		Assert::same('Román (+ 1 další)', $notice->label);
		Assert::same('https://www.luxor.cz/detail-objednavky/00000000-0000-0000-0000-000000000042', $notice->trackingUrl);
	}

	public function testLuxorPickup(): void
	{
		$notice = emailParser()->parse(luxorPickupEmail(ready: true));
		Assert::same('ready_for_pickup', $notice?->status->value);
		Assert::same('Knihkupectví Luxor, Testovací centrum', $notice->pickupName);
		Assert::same(5, $notice->pickupWorkingDays);
	}

	public function testPeneriniConfirmation(): void
	{
		$notice = emailParser()->parse(peneriniPickupEmail());
		Assert::same('preparing', $notice?->status->value);
		Assert::same('000042', $notice->orderReference);
		Assert::same('Penerini', $notice->sender);
		Assert::same('Prodejna Penerini v Brně', $notice->pickupName);
		Assert::same('Tmavá káva 150 g (+ 1 další)', $notice->label);
	}

	public function testPeneriniPickupWithLinksInPlainText(): void
	{
		$email = str_replace(
			'KAVA/150 Testovací káva',
			'[https://example.org/picture KAVA/150 Testovací káva<https://penerini.cz/kava>',
			peneriniPickupEmail(ready: true),
		);
		$notice = emailParser()->parse($email);
		Assert::same('ready_for_pickup', $notice?->status->value);
		Assert::same('Prodejna Penerini v Brně', $notice->pickupName);
		Assert::same('Testovací 1, Brno', $notice->pickupAddress);
		Assert::same('Tmavá káva 150 g (+ 1 další)', $notice->label);
		Assert::same(5, $notice->pickupWorkingDays);
		Assert::null($notice->pickupCode);
	}

	/** @dataProvider rejectedNotices */
	public function testRejectNotice(string $email): void
	{
		Assert::null(emailParser()->parse($email));
	}

	protected function rejectedNotices(): array
	{
		return [
			'luxor-carrier' => [str_replace('Vyzvednutí v prodejně 0 Kč', 'PPL - výdejní místa 0 Kč', luxorPickupEmail())],
			'luxor-ebook' => [str_replace('Vyzvednutí v prodejně 0 Kč', 'Stáhnout digitálně 0 Kč', luxorPickupEmail())],
			'luxor-conflicting-reference' => [str_replace('objednávky je 000042', 'objednávky je 000043', luxorPickupEmail())],
			'penerini-carrier' => [str_replace('Osobní odběr na prodejně v Brně 1 0 Kč', 'Zásilkovna - výdejní místa 1 59 Kč', peneriniPickupEmail())],
			'penerini-conflicting-reference' => [str_replace('číslo 000042', 'číslo 000043', peneriniPickupEmail(ready: true))],
			'penerini-wrong-sender' => [str_replace('eshop@penerini.cz', 'eshop@penerini.cz.example.org', peneriniPickupEmail())],
		];
	}
}

(new StorePickupEmailParserTest)->run();
