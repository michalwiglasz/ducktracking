<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class EmailImportVaseKrmivoTest extends Tester\TestCase
{
	private Nette\Database\Connection $db;
	private EmailImport $import;
	private string $confirm;
	private string $paid;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);

		$this->confirm = $this->shopMail('Potvrzení', 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou.', 1);
		$this->paid = $this->shopMail('Stav', 'Právě jsme přijali platbu (potvrzení platby) k Vaší objednávce 000000042 . Objednávka bude předána expedici ke kompletaci.', 2);
	}


	public function testPaymentForOwnedOrder(): void
	{
		$orderId = $this->import->import(1, $this->confirm)->shipmentId;
		Assert::exception(fn() => $this->import->import(2, $this->paid), NoticeNeedsReview::class);
		Assert::same($orderId, $this->import->import(1, $this->paid)->shipmentId);
		Assert::same('preparing', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId));
	}


	public function testDuplicatePickupNotice(): void
	{
		$ready = $this->shopMail('Stav', 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.', 3);
		$orderId = $this->import->import(1, $this->confirm)->shipmentId;
		Assert::same($orderId, $this->import->import(1, $this->paid)->shipmentId);
		Assert::same($orderId, $this->import->import(1, $ready)->shipmentId);
		Assert::same('ready_for_pickup', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId));
		Assert::same(DuckTracking\Model\Email\ImportOutcome::AlreadyImported, $this->import->import(1, $ready)->outcome);
		Assert::same(3, $this->db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $orderId));
	}


	private function shopMail(string $kind, string $body, int $day): string
	{
		return "From: info@vase-krmivo.cz\r\nDate: $day Jan 2027 10:00:00 +0100\r\nSubject: $kind Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body";
	}
}

(new EmailImportVaseKrmivoTest)->run();
