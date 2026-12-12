<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Carrier\{BalikovnaTrackingParser, PplTrackingFetcher, PplTrackingParser, ZasilkovnaTrackingParser};
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, ShipmentTrackingCheckService, TrackingRegistry, TrackingRunner};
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
}

(new TrackingRunnerTest)->run();
