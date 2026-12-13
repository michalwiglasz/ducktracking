<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\{EmailImport, ImportOutcome, NoticeNeedsReview};
use DuckTracking\Model\Shipment\{ShipmentRepository, ShipmentStatus};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/email.php';

final class EmailImportZasilkovnaTest extends Tester\TestCase
{
	private const Subject = 'Vaše zásilka byla přijata k přepravě';
	private EmailImport $import;
	private ShipmentRepository $shipments;


	protected function setUp(): void
	{
		$container = developmentContainer();
		temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);
		$this->shipments = $container->getByType(ShipmentRepository::class);
	}


	public function testHandoverCreatesAShippedParcelOnlyOnce(): void
	{
		$eml = message('noreply@zasilkovna.cz', self::Subject,
			"Číslo zásilky: Z0000000042. Zásilku připravujeme pro doručení na vaši adresu:\nUkázková 1, 100 00 Praha\n\nCestu zásilky můžete sledovat v aplikaci.");
		$result = $this->import->import(1, $eml);
		Assert::same(ImportOutcome::Created, $result->outcome);
		$shipment = $this->shipments->owned(1, $result->shipmentId);
		Assert::same(ShipmentStatus::Shipped, $shipment->status);
		Assert::same('Z0000000042', $shipment->trackingNumber);
		Assert::same('Ukázková 1, 100 00 Praha', $shipment->pickupAddress);
		Assert::same(ImportOutcome::AlreadyImported, $this->import->import(1, $eml)->outcome);
	}


	public function testHandoverWithoutTrackingNumberNeedsReview(): void
	{
		$eml = message('noreply@zasilkovna.cz', self::Subject, 'O dalším průběhu vás budeme informovat.');
		Assert::exception(fn() => $this->import->import(1, $eml), NoticeNeedsReview::class);
	}
}

(new EmailImportZasilkovnaTest)->run();
