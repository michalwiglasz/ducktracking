<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\{EmailImport, ImportOutcome, NoticeNeedsReview};
use DuckTracking\Model\Shipment\{ShipmentEventRepository, ShipmentRepository, ShipmentStatus};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/email.php';

final class EmailImportZasilkovnaTest extends Tester\TestCase
{
	private const Subject = 'Vaše zásilka byla přijata k přepravě';
	private const RedirectSubject = 'Zásilku jste si úspěšně přesměrovali';
	private EmailImport $import;
	private ShipmentRepository $shipments;
	private ShipmentEventRepository $events;


	protected function setUp(): void
	{
		$container = developmentContainer();
		temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);
		$this->shipments = $container->getByType(ShipmentRepository::class);
		$this->events = $container->getByType(ShipmentEventRepository::class);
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


	public function testRedirectionUpdatesDestinationAndIsDeduplicated(): void
	{
		$handover = message('noreply@zasilkovna.cz', self::Subject, 'Číslo zásilky: Z0000000042.');
		$handover = str_replace('Thu, 31 Dec 2026', 'Wed, 30 Dec 2026', $handover);
		$id = $this->import->import(1, $handover)->shipmentId;
		$this->shipments->save(1, $id, [
			'pickup_name' => 'Původní výdejní místo',
			'pickup_address' => 'Stará 12, Praha',
			'estimated_delivery_at' => new DateTimeImmutable('2027-01-02 12:00:00'),
			'delivery_window_start_at' => new DateTimeImmutable('2027-01-02 10:00:00'),
			'delivery_window_end_at' => new DateTimeImmutable('2027-01-02 12:00:00'),
		]);

		$eml = $this->redirection();
		$result = $this->import->import(1, $eml);
		Assert::same(ImportOutcome::Updated, $result->outcome);
		Assert::same($id, $result->shipmentId);
		$shipment = $this->shipments->owned(1, $id);
		Assert::same(ShipmentStatus::InTransit, $shipment->status);
		Assert::same('Z-BOX Praha, Nová 34 (u vchodu)', $shipment->getDeliveryPlace());
		Assert::null($shipment->estimatedDeliveryAt);
		Assert::null($shipment->deliveryWindowStart);
		Assert::null($shipment->deliveryWindowEnd);
		Assert::null($shipment->codeMask);

		Assert::same(ImportOutcome::AlreadyImported, $this->import->import(1, "X-Test-Export: 2\r\n" . $eml)->outcome);
		$history = $this->events->history(1, $id);
		Assert::same(['delivery_redirected', 'shipped'], array_column($history, 'kind'));
		Assert::same('Z-BOX Praha, Nová 34 (u vchodu)', $history[0]->location);
	}


	public function testLateRedirectionKeepsTheNewerPickupNotice(): void
	{
		$ready = message('noreply@zasilkovna.cz', 'Zásilka je připravena k výdeji',
			'Číslo zásilky: Z0000000042. Adresa: Výdejní 56, Praha Zobrazit na mapě');
		$ready = str_replace('Thu, 31 Dec 2026', 'Fri, 1 Jan 2027', $ready);
		$id = $this->import->import(1, $ready)->shipmentId;
		$this->import->import(1, $this->redirection());
		$shipment = $this->shipments->owned(1, $id);
		Assert::same(ShipmentStatus::ReadyForPickup, $shipment->status);
		Assert::same('Výdejní 56, Praha', $shipment->pickupAddress);
	}


	/** @dataProvider incompleteRedirections */
	public function testIncompleteRedirectionNeedsReview(string $replacement, string $replaced): void
	{
		$eml = str_replace($replaced, $replacement, $this->redirection());
		Assert::exception(fn() => $this->import->import(1, $eml), NoticeNeedsReview::class);
	}


	protected function incompleteRedirections(): array
	{
		return [
			'missing shipment number' => ['', '0000000042'],
			'missing new destination' => ['', 'Nové místo: Z-BOX Praha, Nová 34 (u vchodu)'],
			'conflicting shipment numbers' => ['0000000043 od prodejce. Přesměrování zásilky 0000000042', '0000000042'],
		];
	}


	private function redirection(): string
	{
		$html = '<p>Přesměrování zásilky 0000000042 od testovacího obchodu proběhlo v pořádku.</p>'
			. '<ul><li>Původní místo: Z-BOX Praha, Stará 12</li><li><strong>Nové místo: Z-BOX Praha, Nová 34 (u vchodu)</strong></li></ul>'
			. '<p>Prosíme vyčkejte. Jakmile bude zásilka připravená k vyzvednutí, pošleme vám zprávu.</p>';
		return str_replace('Content-Type: text/plain', 'Content-Type: text/html', message('noreply@zasilkovna.cz', self::RedirectSubject, $html));
	}
}

(new EmailImportZasilkovnaTest)->run();
