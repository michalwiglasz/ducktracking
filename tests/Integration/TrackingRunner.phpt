<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Carrier\{BalikovnaTrackingParser, PplTrackingFetcher, PplTrackingParser, ZasilkovnaTrackingFetcher, ZasilkovnaTrackingParser};
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Shipment\ShipmentService;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, ShipmentTrackingCheckService, TrackingCheckOutcome, TrackingRegistry, TrackingRunner};
use Nette\Caching\Storages\MemoryStorage;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/tracking.php';

final class TrackingRunnerTest extends Tester\TestCase
{
	public function testConcurrentEmailWins(): void
	{
		$container = developmentContainer();
		$db = temporaryDatabase($container);
		$checks = $container->getByType(ShipmentTrackingCheckRepository::class);
		$service = $container->getByType(ShipmentTrackingCheckService::class);
		$ppl = new PplTrackingParser;
		$parcel = deliveredPplParcel();
		$import = $container->getByType(EmailImport::class);
		$message = "From: support@ppl.cz\r\nDate: Tue, 1 Dec 2026 10:00:00 +0000\r\nSubject: Převzali jsme vaši zásilku\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0012";
		$pplId = $import->import(1, $message)->shipmentId;
		$check = due($db, $pplId, $checks);
		$import->import(1, str_replace(['Tue, 1 Dec', 'Převzali jsme vaši zásilku'], ['Wed, 2 Dec', 'Vaši zásilku budeme dnes doručovat'], $message));
		Assert::false($service->apply($check, $parcel, $ppl->parse($parcel, '0012')), 'Concurrent email wins; retry with fresh identity.');
	}


	public function testCooldownAndLateNotice(): void
	{
		$container = developmentContainer();
		$db = temporaryDatabase($container);
		$checks = $container->getByType(ShipmentTrackingCheckRepository::class);
		$service = $container->getByType(ShipmentTrackingCheckService::class);
		$bal = new BalikovnaTrackingParser;
		$pack = new ZasilkovnaTrackingParser;
		$ppl = new PplTrackingParser;
		$parcel = deliveredPplParcel();
		$http = new TrackingHttpStub($parcel);
		$storage = new MemoryStorage;
		$fetch = new PplTrackingFetcher($http, $storage);
		$import = $container->getByType(EmailImport::class);
		$message = "From: support@ppl.cz\r\nDate: Tue, 1 Dec 2026 10:00:00 +0000\r\nSubject: Převzali jsme vaši zásilku\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0012";
		$pplId = $import->import(1, $message)->shipmentId;
		$registry = $container->getByType(TrackingRegistry::class);
		$registry = new TrackingRegistry([$fetch, $registry->fetcher('zasilkovna'), $registry->fetcher('balikovna')], [$ppl, $pack, $bal]);
		$runner = new TrackingRunner($registry, $checks, $service, $storage);
		$http->rateLimited = true;
		due($db, $pplId, $checks);
		Assert::same(1, $runner->run()['failed'], '429 recorded.');
		$requestCount = count($http->calls);
		Assert::same(TrackingCheckOutcome::CoolingDown, $runner->checkShipment(1, $pplId));
		Assert::count($requestCount, $http->calls);
		due($db, $pplId, $checks);
		Assert::same(0, $runner->run()['failed'], 'Carrier cooldown survives repeated invocation.');
		$http->rateLimited = false;
		$runner = new TrackingRunner($registry, $checks, $service, new MemoryStorage);
		$result = $runner->run();
		Assert::same(1, $result['checked']);
		Assert::same('delivered', $db->fetchField('SELECT status FROM shipments WHERE id=?', $pplId));
		$import->import(1, str_replace('Tue, 1 Dec', 'Wed, 2 Dec', $message));
		Assert::same('delivered', $db->fetchField('SELECT status FROM shipments WHERE id=?', $pplId), 'Late email preserves tracking delivery.');
	}


	public function testManualCheckTargetsOneShipmentWithoutWaitingForItsSchedule(): void
	{
		$container = developmentContainer();
		$db = temporaryDatabase($container);
		$checks = $container->getByType(ShipmentTrackingCheckRepository::class);
		$service = $container->getByType(ShipmentTrackingCheckService::class);
		$shipments = $container->getByType(ShipmentService::class);
		$fields = array_replace(pplShipmentFields(), ['carrier' => 'zasilkovna', 'tracking_number' => 'Z0123']);
		$id = $shipments->save(1, null, $fields);
		$otherId = $shipments->save(1, null, array_replace($fields, ['tracking_number' => 'Z0124']));
		$db->query('UPDATE shipment_tracking_checks SET next_check_at=UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE shipment_id=?', $id);

		$http = new TrackingHttpStub(packeta(null, status: '31', address: 'Ukázková 1'));
		$registry = $container->getByType(TrackingRegistry::class);
		$registry = new TrackingRegistry(
			[new ZasilkovnaTrackingFetcher($http), $registry->fetcher('ppl'), $registry->fetcher('balikovna')],
			[$registry->parser('zasilkovna'), $registry->parser('ppl'), $registry->parser('balikovna')],
		);
		$runner = new TrackingRunner($registry, $checks, $service, new MemoryStorage);

		Assert::same(TrackingCheckOutcome::Checked, $runner->checkShipment(1, $id));
		Assert::count(1, $http->calls);
		Assert::same('Ukázková 1', $db->fetchField('SELECT pickup_address FROM shipments WHERE id=?', $id));
		Assert::notNull($db->fetchField('SELECT last_success_at FROM shipment_tracking_checks WHERE shipment_id=?', $id));
		Assert::null($db->fetchField('SELECT last_attempt_at FROM shipment_tracking_checks WHERE shipment_id=?', $otherId));
	}
}

(new TrackingRunnerTest)->run();
