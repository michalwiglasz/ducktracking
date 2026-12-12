<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Carrier\{BalikovnaTrackingParser, PplTrackingFetcher, PplTrackingParser, ZasilkovnaTrackingParser};
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Shipment\{ShipmentService, ShipmentStatus};
use DuckTracking\Model\Tracking\{ShipmentTrackingCheck, ShipmentTrackingCheckRepository, ShipmentTrackingCheckService, TrackingDocument, TrackingFailure, TrackingHttpClient, TrackingRegistry, TrackingRunner};
use Nette\Caching\Storages\MemoryStorage;
use Nette\Database\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

function fails(callable $fn, string $reason): void
{
	try {
		$fn();
	} catch (TrackingFailure $e) {
		check($e->getMessage() === $reason, 'Unexpected failure: ' . $e->getMessage());
		return;
	}
	throw new RuntimeException("Expected $reason");
}

function document(array $data): TrackingDocument
{
	return new TrackingDocument(json_encode($data, JSON_THROW_ON_ERROR), 'application/json', new DateTimeImmutable);
}

function packeta(string $until): TrackingDocument
{
	$data = [['barcode' => 1, 'packetStatusId' => 2, 'storedUntil' => 3, 'canProlong' => 4], 'Z0123', '2', $until, '2099-12-31'];
	return new TrackingDocument('<script id="__NUXT_DATA__">' . json_encode($data) . '</script>', 'text/html', new DateTimeImmutable);
}

$bal = new BalikovnaTrackingParser;
$record = ['packageId' => 'TEST', 'somethingWentWrong' => false, 'isReturning' => false, 'statusMessage' => 'VYZVEDNUTÝ',
	'packageStates' => [['stateId' => '91'], ['stateId' => 'BG1']]];
check($bal->parse(document($record), 'TEST')[0]->status === ShipmentStatus::Delivered, 'Delivery in history.');
fails(fn() => $bal->parse(document($record), 'OTHER'), 'invalid_detail');
fails(fn() => $bal->parse(document(['statusMessage' => 'NEW'] + $record), 'TEST'), 'unmapped');
fails(fn() => $bal->parse(document(['statusMessage' => null, 'packageStates' => [['stateId' => '-3']]] + $record), 'TEST'), 'not_found');
fails(fn() => $bal->parse(new TrackingDocument('<h1>Doručeno</h1>', 'application/json', new DateTimeImmutable), 'TEST'), 'invalid_document');

$pack = new ZasilkovnaTrackingParser;
$doc = packeta('2027-03-28');
$obs = $pack->parse($doc, 'Z0123');
check($obs[0]->pickupUntil->format('Y-m-d H:i:s') === '2027-03-28 21:59:59', 'Prague daylight saving cutoff.');
fails(fn() => $pack->parse($doc, 'Z999'), 'invalid_identity');

$ppl = new PplTrackingParser;
$history = [['code' => 'Delivered.Parcelshop', 'eventDate' => '2026-12-03T11:16:31.1100000+01:00'],
	['code' => 'Delivered', 'eventDate' => '2026-12-03T15:12:59.8270000+01:00']];
$parcel = document(['shipmentId' => '0012', 'lastEventCode' => 'Delivered', 'lastEventDate' => $history[1]['eventDate'], 'events' => $history]);
check(array_column($ppl->parse($parcel, '0012'), 'status') === [ShipmentStatus::ReadyForPickup, ShipmentStatus::Delivered], 'PPL counter and recipient.');
fails(fn() => $ppl->parse($parcel, '12'), 'invalid_detail');

$http = new class($parcel) extends TrackingHttpClient {
	public array $calls = [];
	public bool $rateLimited = false;

	public function __construct(private TrackingDocument $parcel) {}

	public function request(string $url, string $accept, float $deadline, array $headers = [], ?string $body = null): TrackingDocument
	{
		$this->calls[] = [$headers, $body];
		if (str_ends_with($url, 'configuration.js')) {
			return new TrackingDocument('window.env = {"APIGEE_WIDGET_KEY":"test","WIDGET_API_URL":"https://api.dhl.com/ecs/ppl/webapi"};', 'text/javascript', new DateTimeImmutable);
		}
		if ($this->rateLimited) {
			throw new TrackingFailure('http_429', time() + 7200);
		}
		return $this->parcel;
	}
};
$storage = new MemoryStorage;
$fetch = new PplTrackingFetcher($http, $storage);
$fetch->fetch('0012', microtime(true) + 2);
$fetch->fetch('0012', microtime(true) + 2);
check(count($http->calls) === 3 && $http->calls[1][1] === '{}' && in_array('dhl-api-key: test', $http->calls[1][0], true), 'PPL cache and POST.');

$c = Bootstrap::boot();
check($c->getParameter('debugMode'), 'Requires development DB.');
$db = $c->getByType(Connection::class);
foreach (['users', 'shipments', 'shipment_events', 'shipment_tracking_checks', 'shipment_pickup_credentials'] as $table) {
	$db->query("CREATE TEMPORARY TABLE template_$table LIKE $table");
	$db->query("CREATE TEMPORARY TABLE $table LIKE template_$table");
}
$shipments = $c->getByType(ShipmentService::class);
$checks = $c->getByType(ShipmentTrackingCheckRepository::class);
$service = $c->getByType(ShipmentTrackingCheckService::class);
$fields = ['carrier' => 'zasilkovna', 'tracking_number' => 'Z0123', 'tracking_url' => '', 'order_reference' => '', 'pin' => '0001', 'sender' => 'Test', 'label' => ''];
foreach ([1, 2] as $owner) {
	$db->query('INSERT INTO users ?', ['id' => $owner, 'username' => "test$owner", 'password_hash' => 'unused']);
	$ids[$owner] = $shipments->save($owner, null, $fields);
}
$id = $ids[1];
function due(Connection $db, int $id, ShipmentTrackingCheckRepository $checks): ShipmentTrackingCheck
{
	$db->query('UPDATE shipment_tracking_checks SET next_check_at=IF(shipment_id=?, UTC_TIMESTAMP(), NULL)', $id);
	return $checks->next(['zasilkovna','ppl']);
}
$deadline = (new DateTimeImmutable('+3 days', new DateTimeZone('Europe/Prague')))->setTime(23, 59, 59);
$untilDay = $deadline->format('Y-m-d');
foreach ([$untilDay, $untilDay, $deadline->modify('+1 day')->format('Y-m-d'), $untilDay] as $until) {
	$check = due($db, $id, $checks);
	$doc = packeta($until);
	check($service->apply($check, $doc, $pack->parse($doc, 'Z0123')), 'Apply snapshot.');
}
check($db->fetchField("SELECT COUNT(*) FROM shipment_events WHERE source='tracking'") === 3, 'Repeated snapshot, extension and shortening.');
check($db->fetchField('SELECT status FROM shipments WHERE id=?', $ids[2]) === 'registered', 'Isolate owner.');
check($db->fetchField('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id=?', $id)->format('Y-m-d H:i:s') === $deadline->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'Update PIN expiry.');
$check = due($db, $id, $checks);
$shipments->receive(1, $id);
check(!$service->apply($check, $doc, $obs), 'Concurrent manual delivery wins.');
$shipments->undoReceipt(1, $id);
check($checks->next(['zasilkovna'])?->id === $id, 'Resume after undo.');

$import = $c->getByType(EmailImport::class);
$message = "From: support@ppl.cz\r\nDate: Tue, 1 Dec 2026 10:00:00 +0000\r\nSubject: Převzali jsme vaši zásilku\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0012";
$pplId = $import->import(1, $message)->shipmentId;
$check = due($db, $pplId, $checks);
$import->import(1, str_replace(['Tue, 1 Dec', 'Převzali jsme vaši zásilku'], ['Wed, 2 Dec', 'Vaši zásilku budeme dnes doručovat'], $message));
check(!$service->apply($check, $parcel, $ppl->parse($parcel, '0012')), 'Concurrent email wins; retry with fresh identity.');
$registry = $c->getByType(TrackingRegistry::class);
$registry = new TrackingRegistry([$fetch, $registry->fetcher('zasilkovna'), $registry->fetcher('balikovna')], [$ppl, $pack, $bal]);
$runner = new TrackingRunner($registry, $checks, $service, $storage);
$http->rateLimited = true;
due($db, $pplId, $checks);
check($runner->run()['failed'] === 1, '429 recorded.');
due($db, $pplId, $checks);
check($runner->run()['failed'] === 0, 'Carrier cooldown survives repeated invocation.');
$http->rateLimited = false;
$runner = new TrackingRunner($registry, $checks, $service, new MemoryStorage);
$result = $runner->run();
check($result['checked'] === 1 && $db->fetchField('SELECT status FROM shipments WHERE id=?', $pplId) === 'delivered', 'Successful cron batch: ' . json_encode($result) . ' ' . $db->fetchField('SELECT last_error FROM shipment_tracking_checks WHERE shipment_id=?', $pplId));
$import->import(1, str_replace('Tue, 1 Dec', 'Wed, 2 Dec', $message));
check($db->fetchField('SELECT status FROM shipments WHERE id=?', $pplId) === 'delivered', 'Late email preserves tracking delivery.');
echo "OK: HTTP contracts, three parsers, idempotency, owner isolation, IMAP concurrency and carrier cooldown.\n";

$eml = "From: objednavky@martinus.cz\r\nDate: Fri, 11 Dec 2026 10:30:00 +0100\r\nSubject: Zpráva k Vaší objednávce č. 000123\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nObjednavku c. 000123 mate pripraveny v prodejne (Test / tel. 123).";
$id = $import->import(1, $eml)->shipmentId;
check($import->import(1, $eml)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported, 'Repeated Martinus notice.');
$row = $db->fetch('SELECT * FROM shipments WHERE id=?', $id);
check($row->pickup_until === null && $row->last_notice_at->format('H:i:s') === '09:30:00', 'Ready notice without deadline stores its timestamp in UTC.');

$invoice = str_replace(['Zpráva k Vaší objednávce č. 000123', 'Fri, 11 Dec'], ['Faktura, která šetří přírodu', 'Sat, 12 Dec'], $eml);
try {
	$import->import(2, $invoice);
	throw new RuntimeException('Unexpected import of invoice without matching order.');
} catch (DuckTracking\Model\Email\NoticeNeedsReview) {
}
check($import->import(1, $invoice)->shipmentId === $id && $db->fetchField('SELECT status FROM shipments WHERE id=?', $id) === 'delivered', 'Invoice closes the matching order.');

$ikeaConfirmation = "From: do-not-reply@ikea.com\r\nDate: Fri, 11 Dec 2026 10:00:00 +0100\r\nSubject: Potvrzení objednávky\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ";
$ikeaId = $import->import(1, $ikeaConfirmation)->shipmentId;
check($import->import(1, $ikeaConfirmation)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported, 'Repeated IKEA confirmation.');
$ikeaCollected = str_replace(['Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ'],
	['Užíváte si své pohodlí?', 'Objednávka 0000000042 byla vyzvednuta dne pátek, 11.prosince 2026 v 12:00. Výdejní místo - obchodní dům - 123 Stav dopravy: Vyzvednuto Zákazníkem'], $ikeaConfirmation);
check($import->import(1, $ikeaCollected)->shipmentId === $ikeaId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $ikeaId) === 'delivered', 'IKEA order reference links the collection event.');
check($import->import(2, $ikeaConfirmation)->shipmentId !== $ikeaId, 'IKEA imports belong to the mailbox owner.');

$shopMail = static fn(string $kind, string $body, int $day): string =>
	"From: info@vase-krmivo.cz\r\nDate: $day Jan 2027 10:00:00 +0100\r\nSubject: $kind Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body";
$confirm = $shopMail('Potvrzení', 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou.', 1);
$paid = $shopMail('Stav', 'Právě jsme přijali platbu (potvrzení platby) k Vaší objednávce 000000042 . Objednávka bude předána expedici ke kompletaci.', 2);
$ready = $shopMail('Stav', 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.', 3);
$orderId = $import->import(1, $confirm)->shipmentId;
try {
	$import->import(2, $paid);
	throw new RuntimeException('Unexpected import of payment without an owned pickup order.');
} catch (DuckTracking\Model\Email\NoticeNeedsReview) {
}
check($import->import(1, $paid)->shipmentId === $orderId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId) === 'preparing', 'Payment starts order preparation.');
check($import->import(1, $ready)->shipmentId === $orderId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId) === 'ready_for_pickup', 'Pickup notice advances the same order.');
check($import->import(1, $ready)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported
	&& $db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $orderId) === 3, 'Duplicate pickup email preserves history.');
