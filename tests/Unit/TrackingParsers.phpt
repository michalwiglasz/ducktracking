<?php
declare(strict_types=1);

use DuckTracking\Model\Shipment\ShipmentStatus;
use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFailure};
use DuckTracking\Model\Carrier\{BalikovnaTrackingParser, PplTrackingFetcher, PplTrackingParser, ZasilkovnaTrackingParser};
use Nette\Caching\Storages\MemoryStorage;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/tracking.php';

test('Balíkovna ověří identitu, stav a historii', function (): void {
	$bal = new BalikovnaTrackingParser;
	$record = ['packageId' => 'TEST', 'somethingWentWrong' => false, 'isReturning' => false, 'statusMessage' => 'VYZVEDNUTÝ',
		'packageStates' => [['stateId' => '91'], ['stateId' => 'BG1']]];
	Assert::same(ShipmentStatus::Delivered, $bal->parse(document($record), 'TEST')[0]->status, 'Delivery in history.');
	Assert::exception(fn() => $bal->parse(document($record), 'OTHER'), TrackingFailure::class, 'invalid_detail');
	Assert::exception(fn() => $bal->parse(document(['statusMessage' => 'NEW'] + $record), 'TEST'), TrackingFailure::class, 'unmapped');
	Assert::exception(fn() => $bal->parse(document(['statusMessage' => null, 'packageStates' => [['stateId' => '-3']]] + $record), 'TEST'), TrackingFailure::class, 'not_found');
	Assert::exception(fn() => $bal->parse(new TrackingDocument('<h1>Doručeno</h1>', 'application/json', new DateTimeImmutable), 'TEST'), TrackingFailure::class, 'invalid_document');
});

test('Zásilkovna zohlední přechod na letní čas', function (): void {
	$pack = new ZasilkovnaTrackingParser;
	$doc = packeta('2027-03-28');
	$obs = $pack->parse($doc, 'Z0123');
	Assert::same('2027-03-28 21:59:59', $obs[0]->pickupUntil->format('Y-m-d H:i:s'), 'Prague daylight saving cutoff.');
	Assert::exception(fn() => $pack->parse($doc, 'Z999'), TrackingFailure::class, 'invalid_identity');
});

test('Zásilkovna načte výdejní místo a adresu bez opakované ulice', function (): void {
	$parser = new ZasilkovnaTrackingParser;
	$document = packeta('2027-03-28', place: 'Testovací výdejna, Ukázková 1', address: "Ukázková 1\r\n100 00 Praha");
	[$observation] = $parser->parse($document, '0123');
	Assert::same(ShipmentStatus::ReadyForPickup, $observation->status);
	Assert::same('Testovací výdejna', $observation->place);
	Assert::same('Ukázková 1, 100 00 Praha', $observation->address);
});

test('Zásilkovna rozliší doručení na adresu bez zveřejněné adresy', function (): void {
	$parser = new ZasilkovnaTrackingParser;
	[$observation] = $parser->parse(packeta(null, status: '3', place: 'CZ Zásilkovna domů HD'), 'Z0123');
	Assert::same(ShipmentStatus::Delivered, $observation->status);
	Assert::same('Doručení na adresu', $observation->place);
	Assert::null($observation->address);
});

test('Zásilkovna odmítne neznámý stav i se zveřejněnou adresou', function (): void {
	$parser = new ZasilkovnaTrackingParser;
	$document = packeta(null, status: '99', place: 'Testovací výdejna', address: 'Ukázková 1');
	Assert::exception(fn() => $parser->parse($document, 'Z0123'), TrackingFailure::class, 'unmapped');
});

test('PPL rozliší předání výdejně a příjemci', function (): void {
	$ppl = new PplTrackingParser;
	$parcel = deliveredPplParcel();
	Assert::same([ShipmentStatus::ReadyForPickup, ShipmentStatus::Delivered], array_column($ppl->parse($parcel, '0012'), 'status'), 'PPL counter and recipient.');
	Assert::exception(fn() => $ppl->parse($parcel, '12'), TrackingFailure::class, 'invalid_detail');
});

test('PPL načte konfiguraci jen při prvním dotazu', function (): void {
	$http = new TrackingHttpStub(deliveredPplParcel());
	$fetch = new PplTrackingFetcher($http, new MemoryStorage);
	$fetch->fetch('0012', microtime(true) + 2);
	$fetch->fetch('0012', microtime(true) + 2);
	Assert::count(3, $http->calls);
	Assert::same('{}', $http->calls[1][1]);
	Assert::contains('dhl-api-key: test', $http->calls[1][0]);
});
