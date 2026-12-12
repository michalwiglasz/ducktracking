<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
$container = DuckTracking\Bootstrap::boot();
if ($container->getParameter('debugMode') !== true) {
	throw new RuntimeException('Spouštějte jen v lokálním Compose prostředí.');
}
$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
$events = $container->getByType(DuckTracking\Model\Shipment\ShipmentEventService::class);
$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
$connection = $container->getByType(Nette\Database\Connection::class);
check($connection->fetchField('SELECT @@session.time_zone') === '+00:00', 'Databázové spojení musí používat UTC.');
$connection->query("SET SESSION time_zone = '+02:00'");
$connection->reconnect();
check($connection->fetchField('SELECT @@session.time_zone') === '+00:00', 'Obnovené spojení musí používat UTC.');
$db = $connection->getPdo();
function check(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}
function denied(callable $fn): void
{
	try {
		$fn();
	} catch (DomainException) {
		return;
	}
	throw new RuntimeException('Operace měla být odmítnuta.');
}
$users = [];
$name = 'test-' . bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(16));
try {
	foreach ([$name,$name . '-other'] as $login) {
		$db->prepare('INSERT INTO users(username,password_hash) VALUES (?,?)')->execute([$login,password_hash($password,PASSWORD_DEFAULT)]);
		$users[] = (int)$db->lastInsertId();
	}
	[$a,$b] = $users;
	$fields = ['carrier'=>'alza','tracking_number'=>'','order_reference'=>'TEST-01','sender'=>'Alza','label'=>'První objednávka','tracking_url'=>'https://www.alza.cz/','pin'=>'001234'];
	$registry = $container->getByType(DuckTracking\Model\Carrier\CarrierRegistry::class);
	$expectedCarriers = ['in_store_pickup', 'alza', 'balikovna', 'dpd', 'gls', 'ikea', 'martinus', 'ppl', 'vase-krmivo', 'zasilkovna'];
	check(array_keys($registry->labels()) === $expectedCarriers, 'Registrace dopravců a osobního odběru.');
	$dpd = $registry->get('dpd');
	$dpd->validateTrackingUrl($dpd->trackingUrl(null, '00042'));
	$schema = $db->query("SHOW COLUMNS FROM shipments LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
	preg_match_all("/'([^']+)'/", $schema['Type'], $states);
	check($states[1] === array_column(DuckTracking\Model\Shipment\ShipmentStatus::cases(), 'value'), 'Stavy PHP a databáze se liší.');
	foreach ($expectedCarriers as $carrier) {
		$sample = array_replace($fields, ['carrier'=>$carrier, 'tracking_url'=>'', 'pin'=>'', 'tracking_number'=>" 00\u{00a0}A\t 123 "]);
		$normalized = $service->save($b, null, $sample);
		$record = $shipments->owned($b, $normalized);
		check($record->trackingNumber === '00A123' && $record->carrier === $registry->get($carrier), 'Normalizace pro ' . $carrier);
		if ($carrier === 'in_store_pickup') {
			check($record->status === DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup
				&& $events->history($b, $normalized)[0]->status === $record->status, 'Osobní odběr je připraven i v historii.');
		}
		denied(fn() => $service->save($b, null, array_replace($sample, ['tracking_number'=>'00A123'])));
	}
	$id = $service->save($a,null,$fields);
	check($codes->reveal($a,$id) === '001234','PIN se změnil.');
	check(!in_array($id, array_column($shipments->overview($b), 'id')), 'Cizí zásilka v seznamu.');
	denied(fn()=>$codes->reveal($b,$id));
	denied(fn()=>$service->receive($b,$id));
	denied(fn()=>$service->save($b,$id,$fields));
	denied(fn()=>$service->save($a,null,array_replace($fields,['tracking_url'=>'https://www.alza.cz.example.org/'])));
	$service->save($a,$id,array_replace($fields,['label'=>'Změna','pin'=>'']));
	check($shipments->owned($a,$id)->label === 'Změna' && $codes->reveal($a,$id) === '001234','Úprava zásilky.');
	$service->receive($a,$id);
	$service->receive($a,$id);
	denied(fn()=>$codes->reveal($a,$id));
	check($shipments->owned($a,$id)->status->value === 'delivered','Uzavření zásilky.');
	$stmt = $db->prepare('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?');
	$stmt->execute([$id]);
	check((int)$stmt->fetchColumn() === 2,'Opakované uzavření vytvořilo událost.');
	// Exercise the real Nette form, session cookie rotation and CSRF validation.
	$cookies = [];
	$send = static function (string $url, $context): array {
		$stream = fopen($url, 'rb', false, $context);
		$headers = stream_get_meta_data($stream)['wrapper_data'];
		$body = stream_get_contents($stream);
		fclose($stream);
		return [$headers, $body];
	};
	$request = function (?array $data=null, string $url='/', ?string $site='same-origin') use (&$cookies, $send): array {
		$headers = ['Cookie: ' . implode('; ', $cookies)];
		if ($data !== null) {
			$headers[] = 'Content-Type: application/x-www-form-urlencoded';
			$headers[] = 'Origin: http://localhost';
			if ($site !== null) {
				$headers[] = 'Sec-Fetch-Site: ' . $site;
			}
		}
		$context = stream_context_create(['http'=>['method'=>$data === null ? 'GET' : 'POST',
			'header'=>$headers,'content'=>$data === null ? '' : http_build_query($data),'follow_location'=>0,'ignore_errors'=>true]]);
		[$responseHeaders, $body] = $send('http://localhost' . $url, $context);
		foreach ($responseHeaders as $header) {
			if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i',$header,$m)) {
				$cookies[$m[1]] = $m[1] . '=' . $m[2];
			}
		}
		return [$responseHeaders[0],$body];
	};
	[$status, $page] = $request(null, '/login');
	check(!str_contains($page, 'name="csrf"'), 'Přihlášení nevyžaduje token.');
	[$status] = $request(['_do'=>'login-submit'], '/login', 'cross-site');
	check(str_contains($status,'403'),'CSRF neodmítnuto: ' . $status);
	[$status] = $request(['_do'=>'login-submit','username'=>$name,'password'=>$password,'submit'=>'Přihlásit'], '/login');
	check(str_contains($status,'303'),'Přihlášení přes web selhalo.');
	[$importStatus, $importPage] = $request(null, '/shipments/import');
	check(str_contains($importStatus, '200') && str_contains($importPage, 'type="file"'), 'GET zobrazí formulář importu.');
	[, $page] = $request();
	check(str_contains($page,'Moje zásilky') && str_contains($page,'data-reference="TEST-01"'),'Přehled přes HTTP selhal.');
	check(str_contains($page, 'pull-refresh.js') && str_contains($page, 'id="pull-refresh"') && str_contains($page, 'theme.js'), 'Načtení gesta a motivu na přehledu.');
	check(!str_contains($page, 'id="frm-shipment"'), 'Formulář patří na samostatnou stránku.');
	[$status, $addPage] = $request(null, '/shipments/add');
	check(!str_contains($addPage, 'pull-refresh.js') && str_contains($addPage, 'theme.js'), 'Gesto patří pouze na přehled.');
	foreach (['form-label', 'form-select', 'form-control', 'btn btn-primary'] as $class) {
		check(str_contains($addPage, $class), 'Bootstrap vykreslení formuláře: ' . $class);
	}
	check(str_contains($status, '200') && str_contains($addPage, 'Povinné kromě objednávek Alzy, IKEA, Martinusu a Vaše-krmivo.cz'), 'Označení povinných polí.');
	[$status] = $request(array_replace($fields,[
		'_do'=>'shipment-submit', 'submit'=>'Přidat zásilku', 'carrier'=>'ppl',
		'tracking_number'=>'001122', 'order_reference'=>'', 'tracking_url'=>'', 'label'=>'Balík z formuláře',
	]), '/shipments/add');
	check(str_contains($status,'303'),'Vložení přes web selhalo.');
	[, $page] = $request();
	check(str_contains($page,'data-bs-toggle="dropdown"') && !str_contains($page,'001234') && str_contains($page,'data-mask="******"') && str_contains($page,'data-bs-toggle="modal"'),'PIN a potvrzovací modal v přehledu.');
	$active = $shipments->overview($a)[0];
	$db->prepare("UPDATE shipments SET pickup_name='Testovací box', pickup_address='Ukázková 12', estimated_delivery_at='2026-01-02 12:00:00' WHERE id=?")->execute([$active->id]);
	[, $page] = $request();
	check(str_contains($page, 'Testovací box, Ukázková 12'), 'Místo doručení na kartě zásilky.');
	check(!str_contains($page, 'Odhad doručení:'), 'Termíny zůstávají na detailu.');
	$detail = '/shipments/' . $active->id;
	$trackingLink = 'href="https://www.ppl.cz/vyhledat-zasilku?shipmentId=001122" target="_blank"';
	check(str_contains($page, $detail) && str_contains($page, 'data-reference="001122"') && str_contains($page, 'Alza') && str_contains($page, $trackingLink), 'Proklik na detail a odesílatel.');
	[$status, $page] = $request(null, $detail);
	check(str_contains($page, $trackingLink), 'Sledování z detailu se otevře v nové kartě.');
	check(str_contains($status, '200') && str_contains($page, 'Historie zásilky') && str_contains($page, 'Ručně') && str_contains($page, '2. 1. 2026 13:00'), 'Historie na detailu.');
	$edit = $detail . '/edit';
	$db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$active->id]);
	[, $overview] = $request();
	check(str_contains($overview, 'bg-warning-subtle border-warning') && !str_contains($overview, 'bi-geo-alt-fill'), 'Zvýraznění zásilky k vyzvednutí bez ikony stavu.');
	$setDeadline = $db->prepare('UPDATE shipments SET pickup_until=? WHERE id=?');
	$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Prague'));
	$utc = new DateTimeZone('UTC');
	foreach ([
		[$now->modify('-2 days'), 'Zmeškané', 'Lhůta pro vyzvednutí uplynula'],
		[$now->modify('tomorrow midnight'), 'K vyzvednutí', '(zítra)'],
		[$now->modify('+3 days'), 'K vyzvednutí', '(za 3 dny)'],
	] as [$deadline, $heading, $expected]) {
		$setDeadline->execute([$deadline->setTimezone($utc)->format('Y-m-d H:i:s'), $active->id]);
		[, $overview] = $request();
		$doc = new DOMDocument;
		$doc->loadHTML($overview, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($doc);
		$cards = $xpath->query("//section[h2='$heading']//article[.//button[@data-reference='001122']]");
		check($cards->length === 1 && str_contains($cards->item(0)->textContent, $expected), 'Sekce a lhůta: ' . $heading);
		if ($heading === 'Zmeškané') {
			check(!str_contains($cards->item(0)->textContent, '(za 3 dny)') && str_contains($request(null, $detail)[1], $expected),
				'Prošlá lhůta je vidět i na detailu.');
			$shipment = $shipments->owned($a, $active->id);
			$cutoff = DateTimeImmutable::createFromInterface($shipment->pickupUntil);
			check($shipment->hasMissedPickup($cutoff) && !$shipment->hasMissedPickup($cutoff->modify('-1 second')), 'Přesná hranice vyzvednutí.');
		}
	}
	$setDeadline->execute([null, $active->id]);
	$db->prepare("UPDATE shipments SET status='registered' WHERE id=?")->execute([$active->id]);
	$receive = $detail . '/receive';
	$reveal = $detail . '/code';
	check(str_contains($page, $edit) && str_contains($page, $receive) && str_contains($page, '/shipments/codes') && !str_contains($page, '001234'), 'Akce detailu.');
	[, $codePage] = $request(null, $reveal);
	check(!str_contains($codePage, '001234'), 'Přímé otevření stránky nezveřejní PIN.');
	$foreign = '/shipments/' . $shipments->overview($b)[0]->id;
	foreach ([$foreign, $foreign . '/edit', $foreign . '/code'] as $url) {
		[$status] = $request(null, $url);
		check(str_contains($status, '404'), 'Izolace vlastníka na stránce ' . $url);
	}
	[, $page] = $request(null, $edit);
	check(str_contains($page, 'value="001122"'), 'Předvyplnění úpravy zásilky.');
	[$status] = $request(array_replace($fields, [
		'_do'=>'shipment-submit', 'carrier'=>'ppl', 'tracking_number'=>'001122',
		'order_reference'=>'', 'tracking_url'=>'', 'pin'=>'', 'label'=>'Upraveno z formuláře',
	]), $edit);
	check(str_contains($status, '303') && $shipments->owned($a, $active->id)->label === 'Upraveno z formuláře',
		'Úprava přes presenter musí zachovat identitu zásilky.');
	[$status] = $request(null, $receive);
	check(str_contains($status,'405'), 'Převzetí přes GET musí být odmítnuto.');
	$db->prepare('UPDATE shipment_pickup_credentials SET ciphertext=? WHERE shipment_id=?')->execute(['invalid-test-cipher', $active->id]);
	foreach (['/', $detail] as $path) {
		[$status, $masked] = $request(null, $path);
		check(str_contains($status, '200') && str_contains($masked, 'data-mask="******"'), 'GET nepotřebuje dešifrovat PIN.');
	}
	$codes->save($a, $active->id, '00  1234');
	[, $page] = $request();
	check(str_contains($page, 'data-mask="**  ****"') && !str_contains($page,'00  1234'), 'Maska zachovává mezery.');
	[$status] = $request(null, '/shipments/codes');
	check(str_contains($status, '405'), 'Odkrytí vyžaduje POST.');
	[$status] = $request([], '/shipments/codes', 'same-site');
	check(str_contains($status, '403'), 'Odkrytí ověřuje CSRF.');
	$strictCookie = Nette\Http\Helpers::StrictCookieName;
	check(isset($cookies[$strictCookie]) && str_contains($request([], '/shipments/codes', null)[0], '200'),
		'Prohlížeč bez Fetch Metadata používá záložní cookie Nette.');
	unset($cookies[$strictCookie]);
	check(str_contains($request([], '/shipments/codes', null)[0], '403'), 'Bez hlavičky i záložní cookie se požadavek odmítne.');
	[, $json] = $request([], '/shipments/codes');
	check(json_decode($json, true, flags: JSON_THROW_ON_ERROR) === [$active->id => '00  1234'], 'Jen aktivní PIN vlastníka.');
	[, $json] = $request([], '/shipments/codes?shipmentId=' . $shipments->overview($b)[0]->id);
	check(json_decode($json, true) === [], 'Odkrytí cizí zásilky je prázdné.');
	$db->prepare('UPDATE shipment_pickup_credentials SET expires_at=UTC_TIMESTAMP() WHERE shipment_id=?')->execute([$active->id]);
	[, $json] = $request([], '/shipments/codes');
	check(json_decode($json, true) === [] && !str_contains($request()[1], 'data-mask="**  ****"'), 'Prošlý kód je nedostupný.');
	$codes->save($a, $active->id, '001234');
	[$status] = $request([], $receive);
	check(str_contains($status,'303') && $shipments->owned($a, $active->id)->status->value === 'delivered', 'Převzetí přes presenter.');
	// Freeze MariaDB time on this connection to exercise the exact 72-hour boundary.
	$db->exec('SET timestamp = UNIX_TIMESTAMP()');
	$age = $db->prepare('UPDATE shipments SET status_at=UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id=?');
	$age->execute([$active->id]);
	check(in_array($active->id, array_column($shipments->overview($a), 'id')), 'Přesně 72 hodin patří do přehledu.');
	$db->prepare('UPDATE shipments SET status_at=status_at - INTERVAL 1 SECOND WHERE id=?')->execute([$active->id]);
	check(!in_array($active->id, array_column($shipments->overview($a), 'id')), 'Archivovaná zásilka v přehledu.');
	check(!in_array($active->id, array_column($shipments->archive($b), 'id')), 'Archiv cizího účtu.');
	[$archiveStatus, $archivePage] = $request(null, '/shipments/archive');
	check(str_contains($archiveStatus, '200') && str_contains($archivePage, $detail . '/undo'), 'Archiv a akce zásilky.');
	$db->exec('SET timestamp = DEFAULT');
	$db->prepare('UPDATE shipments SET status_at=UTC_TIMESTAMP() WHERE id=?')->execute([$active->id]);
	$undo = $detail . '/undo';
	[, $page] = $request();
	check(str_contains($page, $undo) && !str_contains($page, '001234'), 'Uzavřená zásilka skryje PIN a nabídne vrácení.');
	denied(fn() => $service->undoReceipt($b, $active->id));
	[$status] = $request([], $undo);
	check(str_contains($status, '303') && $shipments->owned($a, $active->id)->status->value === 'registered'
		&& $codes->reveal($a, $active->id) === '001234', 'Obnovení předchozí fáze a PINu.');
	$service->undoReceipt($a, $active->id);
	$service->receive($a, $active->id);
	check(count($events->history($a, $active->id)) === 4, 'Historie opakovaného potvrzení.');
	[$status, $importPage] = $request(null, '/shipments/import');
	check(str_contains($status, '200') && str_contains($importPage, 'multipart/form-data')
		&& str_contains($importPage, 'type="file"') && str_contains($page, '/email-import.js'), 'Formulář importu a přetažení na přehled.');
	$upload = function (string $contents, string $filename = 'zprava.eml', string $site = 'same-origin') use (&$cookies, $request, $send): array {
		$boundary = bin2hex(random_bytes(12));
		$body = "--$boundary\r\nContent-Disposition: form-data; name=\"email\"; filename=\"$filename\"\r\n"
			. "Content-Type: message/rfc822\r\n\r\n$contents\r\n--$boundary--\r\n";
		$context = stream_context_create(['http' => ['method' => 'POST', 'follow_location' => 0, 'ignore_errors' => true,
			'header' => ['Cookie: ' . implode('; ', $cookies), "Sec-Fetch-Site: $site", "Content-Type: multipart/form-data; boundary=$boundary"],
			'content' => $body]]);
		[$responseHeaders, $page] = $send('http://localhost/shipments/import', $context);
		$status = $responseHeaders[0];
		foreach ($responseHeaders as $header) {
			if (str_starts_with($header, 'Location: ')) {
				$location = substr($header, strlen('Location: '));
				[, $page] = $request(null, parse_url($location, PHP_URL_PATH) . '?' . parse_url($location, PHP_URL_QUERY));
			}
		}
		return [$status, $page];
	};
	$makeEmail = static fn(string $subject, string $day) => "From: support@ppl.cz\r\nDate: $day Jun 2026 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "Odesílatel: Test Číslo zásilky: 0004567 PIN pro převzetí zásilky: 0042";
	$ready = $makeEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
	$forwarders = $container->getByType(DuckTracking\Model\Email\Inbound\AllowedForwarderService::class);
	$forwarder = 'test@example.org';
	$forwarders->add($b, $forwarder);
	[, $mailPage] = $request(null, '/mail');
	$senders = $container->getByType(DuckTracking\Model\Email\EmailParser::class)->supportedSenders();
	check(in_array('objednavky@martinus.cz', $senders, true) && in_array('do-not-reply@ikea.com', $senders, true)
		&& in_array('information@cm.order.email.ikea.com', $senders, true), 'Seznam obsahuje odesílatele Martinusu a obě adresy IKEA.');
	$mailDocument = new DOMDocument;
	$mailDocument->loadHTML($mailPage, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
	$listed = (new DOMXPath($mailDocument))->query('//ul[@aria-labelledby="notice-senders"]/li');
	check(array_map(static fn(DOMNode $item) => trim($item->textContent), iterator_to_array($listed)) === $senders,
		'Veřejný seznam adres se shoduje s registrovanými parsery.');
	check(!str_contains($mailPage, $forwarder), 'Seznam přeposílatelů je soukromý.');
	$form = ['_do' => 'forwarder-submit', 'address' => 'test@EXAMPLE.ORG'];
	check(str_contains($request($form, '/mail', 'cross-site')[0], '403'), 'Přidání adresy ověřuje CSRF.');
	foreach ([1, 2] as $attempt) {
		check(str_contains($request($form, '/mail')[0], '303'), 'Přidání povolené adresy.');
	}
	check($forwarders->addresses($a) === [$forwarder] && str_contains($request(null, '/mail')[1], $forwarder), 'Opakované přidání jedné adresy.');
	$automatic = $container->getByType(DuckTracking\Model\Email\Inbound\ImportedMessageService::class);
	$raw = str_replace('0004567', '0009876', $ready);
	$delivery = static fn(string $id, ?string $sender, string $body, string $source = 'fixture') =>
		new DuckTracking\Model\Email\Inbound\IncomingEmail($a, $source, $id, $sender, $body);
	$receive = static fn(...$args) => $automatic->receive($delivery(...$args))->value;
	check($receive('1', null, $raw) === 'sender_denied' && $receive('2', 'other@example.org', $raw) === 'sender_denied',
		'Zpráva s chybějícím či nepovoleným přeposílatelem se odmítne.');
	check($receive('3', $forwarder, 'unknown') === 'needs_review', 'Neznámá šablona.');
	check($receive('4', $forwarder, str_repeat('x', 2097153)) === 'too_large', 'Omezení velikosti před parsováním.');
	$connection = $container->getByType(Nette\Database\Connection::class);
	try {
		$connection->transaction(function () use ($receive, $forwarder, $raw): void {
			check($receive('5', $forwarder, $raw) === 'created', 'První pokus před výpadkem.');
			throw new LogicException('interrupted');
		});
	} catch (LogicException $e) {
		check($e->getMessage() === 'interrupted', 'Simulované přerušení.');
	}
	check($receive('5', $forwarder, $raw) === 'created' && $receive('5', $forwarder, $raw) === 'created',
		'Opakování po rollbacku a zopakování již potvrzeného doručení.');
	check($receive('5', $forwarder, $raw, 'second-source') === 'duplicate', 'Stejné avízo z jiného zdroje.');
	$later = str_replace('0004567', '0009876', $makeEmail('Vaši zásilku budeme dnes doručovat', '10'));
	check($receive('6', $forwarder, $later) === 'updated', 'Další avízo k téže zásilce.');
	check(str_contains($request(['address' => $forwarder], '/mail/remove')[0], '303')
		&& $forwarders->addresses($a) === [] && $forwarders->permits($b, $forwarder), 'Odebrání adresy jen přihlášeného uživatele.');
	check($receive('7', $forwarder, $raw) === 'sender_denied', 'Odebraná adresa se odmítá.');
	$other = $service->save($b, null, array_replace($fields, ['carrier' => 'ppl', 'tracking_number' => '0004567', 'tracking_url' => '']));
	check(str_contains($upload($ready, site: 'cross-site')[0], '403'), 'Import ověřuje CSRF.');
	check(str_contains($upload('Neznámá zpráva')[1], 'nepodařilo rozpoznat'), 'Odmítnutí neznámé šablony.');
	check(str_contains($upload($ready, 'soubor.txt')[1], 'Vyberte jeden soubor'), 'Kontrola typu souboru.');
	[$status, $page] = $upload($ready);
	check(str_contains($status, '303') && str_contains($page, 'Zásilka Test - 0004567 (PPL) byla přidána.'), 'Hláška po založení zásilky.');
	$lookup = $db->prepare('SELECT id FROM shipments WHERE user_id = ? AND tracking_key = ?');
	$lookup->execute([$a, '0004567']);
	$imported = (int) $lookup->fetchColumn();
	check($codes->reveal($a, $imported) === '0042' && $shipments->owned($b, $other)->status->value === 'registered',
		'PIN a oddělení importu mezi účty.');
	check(str_contains($upload("X-Export: 2\r\n" . $ready)[1], 'Toto avízo už je u zásilky Test - 0004567 (PPL) uložené.') && count($events->history($a, $imported)) === 1,
		'Opakované avízo se sloučí i po změně transportní hlavičky.');
	[, $page] = $upload($makeEmail('Převzali jsme vaši zásilku', '8'));
	check(str_contains($page, 'Zásilka Test - 0004567 (PPL) byla aktualizována.'), 'Hláška po aktualizaci historie.');
	check($shipments->owned($a, $imported)->status->value === 'ready_for_pickup' && count($events->history($a, $imported)) === 2,
		'Starší avízo doplní jen historii.');
	$codes->save($a, $imported, '0001');
	$upload($makeEmail('Vaše zásilka na vás stále čeká ve výdejním místě', '10'));
	check(count($events->history($a, $imported)) === 3 && $codes->reveal($a, $imported) === '0001', 'Zachování ručního PINu.');
	$reminder = $makeEmail('Úložní doba vaší zásilky zítra skončí', '11') . ' nejpozději však do 12.06.2026 15:00';
	$upload($reminder);
	$expiry = $db->prepare('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id = ?');
	$expiry->execute([$imported]);
	check($expiry->fetchColumn() === '2026-06-12 13:00:00', 'Připomínka upraví platnost uloženého PINu.');
	$attemptNumber = '0005678';
	$delivery = str_replace('0004567', $attemptNumber, $makeEmail('Vaši zásilku budeme dnes doručovat', '8'))
		. ' dnes vám budeme v čase 13:47 - 14:47 doručovat';
	$failure = str_replace(['0004567', '10:00:00'], [$attemptNumber, '10:00:38'], $makeEmail('Doručení Vaší zásilky se nezdařilo', '9'));
	$upload($delivery);
	$lookup->execute([$a, $attemptNumber]);
	$attemptId = (int) $lookup->fetchColumn();
	check($shipments->owned($a, $attemptId)->deliveryWindowEnd !== null, 'Původní okno rozvozu.');
	$upload($failure);
	$attempt = $shipments->owned($a, $attemptId);
	check($attempt->status->value === 'in_transit' && $attempt->deliveryWindowEnd === null
		&& str_contains($request()[1], 'Neúspěšný pokus o doručení'), 'Neúspěšný pokus je viditelný v přehledu a ukončí okno.');
	$forward = "From: test@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "----- Přeposlaná zpráva -----\nOd: support@ppl.cz\nDatum: út 9. 6. 2026 v 12:00\n"
		. "Předmět: Doručení Vaší zásilky se nezdařilo\n\n" . explode("\r\n\r\n", $failure, 2)[1];
	check(str_contains($upload($forward)[0], '303') && count($events->history($a, $attemptId)) === 2,
		'Originál a přeposlaná kopie s minutovou přesností odpovídají jedné události.');
	$upload(str_replace('8 Jun', '10 Jun', $delivery));
	check($shipments->owned($a, $attemptId)->deliveryWindowEnd !== null
		&& !str_contains($request()[1], 'Neúspěšný pokus o doručení')
		&& str_contains($request(null, '/shipments/' . $attemptId)[1], 'Neúspěšný pokus o doručení'),
		'Nový rozvoz obnoví okno a neúspěšný pokus zůstane v historii.');
	// Import one synthetic order through HTTP and keep a user-edited label across later notices.
	$orderMail = static fn(string $subject, string $body, int $day) => "From: sluzebnicek@alza.cz\r\nDate: $day Jan 2027 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
		. "<p>Objednávka 000456 Doprava - AlzaBox</p>$body";
	$products = '<a href="https://www.alza.cz/kod/TEST1">Testovací výrobek</a> <a href="https://www.alza.cz/kod/TEST2">Další výrobek</a>';
	$newOrder = $orderMail('Už to chystáme. / Obj. č. 000456', $products, 1);
	check(str_contains($upload($newOrder)[0], '303'), 'Import objednávky Alzy.');
	$orderLookup = $db->prepare('SELECT id FROM shipments WHERE user_id=? AND order_reference=?');
	$orderLookup->execute([$a, '000456']);
	$orderId = (int) $orderLookup->fetchColumn();
	$order = $shipments->owned($a, $orderId);
	check($order->sender === 'Alza.cz' && $order->label === 'Testovací výrobek (+ 1 další)' && $order->trackingNumber === null, 'Popisek Alzy při dvou výrobcích bez cen.');
	$db->prepare('UPDATE shipments SET sender=NULL WHERE user_id=? AND id=?')->execute([$a, $orderId]);
	$upload($newOrder);
	check(count($events->history($a, $orderId)) === 1 && $shipments->owned($a, $orderId)->sender === 'Alza.cz', 'Opakované avízo doplní odesílatele bez další události.');
	$service->save($a, $orderId, array_replace($fields, ['order_reference'=>'000456', 'label'=>'Moje poznámka', 'sender'=>'Vlastní název', 'pin'=>'']));
	$delay = $orderMail('Informace o zpoždění objednávky č. 000456', "Předpokládaný termín doručení je nejpozději 3.1. 18:00 $products", 2);
	$upload($delay);
	$order = $shipments->owned($a, $orderId);
	check($order->sender === 'Vlastní název' && $order->label === 'Moje poznámka' && $order->status->value === 'preparing' && $order->estimatedDeliveryAt->format('H:i') === '17:00', 'Zpoždění zachová popisek a fázi.');
	$readyOrder = $orderMail('Připraveno v AlzaBoxu / Obj. č. 000456',
		'<p>Kód pro vyzvednutí:</p><b>001&nbsp;234</b><p>K vyzvednutí do: 3. 1. 2099 18:00</p>', 3);
	check(str_contains($upload($readyOrder)[0], '303') && $codes->reveal($a, $orderId) === '001234'
		&& $shipments->owned($a, $orderId)->pickupUntil?->format('Y-m-d H:i') === '2099-01-03 17:00',
		'HTML výzva Alzy uloží PIN s úvodními nulami i lhůtu.');
	$upload($readyOrder);
	check(count($events->history($a, $orderId)) === 3 && $codes->reveal($a, $orderId) === '001234',
		'Opakovaná výzva Alzy zachová PIN a historii.');
	$service->save($a, null, array_replace($fields, ['order_reference'=>'000456', 'tracking_number'=>'SPLIT', 'pin'=>'']));
	check(str_contains($upload($delay)[1], 'více zásilek'), 'Nejednoznačná rozdělená objednávka.');
	$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
	$qrId = $service->save($a, null, $qrFields);
	$qrDetail = '/shipments/' . $qrId;
	foreach (['/', $qrDetail] as $path) {
		[, $html] = $request(null, $path);
		check(substr_count($html, 'id="shipment-modal"') === 1 && substr_count($html, 'data-action="qr"') === 1
			&& !str_contains($html, '00  1234'), 'Sdílený modal bez výdejního kódu.');
		$document = new DOMDocument;
		$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($document);
		$buttons = $xpath->query('//button[@data-bs-target="#shipment-modal" and @data-reference="QR-TEST"]');
		check($buttons->length === 3, 'QR, převzetí i smazání předávají číslo vybrané zásilky.');
		$logo = $xpath->evaluate('string(//article[.//button[@data-reference="QR-TEST"]]//img/@src)');
		check(parse_url($logo, PHP_URL_PATH) === '/carriers/zasilkovna.svg' && preg_match('/[?&]v=\d+/', $logo), 'Verzované logo přes Nette Assets.');
		foreach ($buttons as $button) {
			check($button->getAttribute('data-description') === $shipments->owned($a, $qrId)->getDescription()
				&& $button->getAttribute('data-carrier-icon') === $logo,
				'Popis a logo vybrané zásilky v modalu.');
		}
	}
	$qrUrl = $qrDetail . '/pickup-qr';
	check(str_contains($request(null, $qrUrl)[0], '405'), 'QR vyžaduje POST.');
	check(str_contains($request([], $qrUrl, 'cross-site')[0], '403'), 'QR vyžaduje CSRF.');
	$foreignQr = $service->save($b, null, $qrFields);
	foreach (['/shipments/' . $foreignQr . '/pickup-qr', $detail . '/pickup-qr'] as $url) {
		check(str_contains($request([], $url)[0], '404'), 'QR jen pro vlastníka a podporovaného dopravce.');
	}
	[$status, $body] = $request([], $qrUrl);
	$qr = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
	check(str_contains($status, '200') && $qr['code'] === '00  1234'
		&& str_contains($qr['image'], '<svg'), 'Čitelný PIN a SVG obrázek.');
	$renderer = new DuckTracking\Presentation\Accessory\QrRenderer();
	$expectedSvg = $renderer->render('00  1234');
	check($qr['image'] === $expectedSvg, 'QR odpovídá obsahu a korekci M podle předlohy.');
	$service->receive($a, $qrId);
	check(str_contains($request([], $qrUrl)[0], '404') && !str_contains($request(null, $qrDetail)[1], 'data-action="qr"'),
		'Po převzetí již QR není dostupné.');
	[$status] = $request([], '/logout');
	check(str_contains($status, '303'), 'Odhlášení přes presenter.');
	[$status, $page] = $request();
	check(!str_contains($page, 'Moje zásilky') && str_contains($status, '302'), 'Po odhlášení je přehled soukromý.');
	echo "OK: evidence, izolace účtů, PIN, historie, přihlášení a CSRF přes HTTP.\n";
} finally {
	foreach ($users as $id) {
		$db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
	}
}
