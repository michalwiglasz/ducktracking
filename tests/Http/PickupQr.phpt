<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('QR v přehledu a detailu, autorizace a skrytí po převzetí', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$fields = shipmentFields();
	$browser = new Browser($container);
	$browser->login($accounts);

	$detail = '/shipments/' . $service->save($owner, null, $fields);
	$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
	$qrId = $service->save($owner, null, $qrFields);
	$qrDetail = '/shipments/' . $qrId;
	foreach (['/', $qrDetail] as $path) {
		[, $html] = $browser->request(null, $path);
		Assert::true(substr_count($html, 'id="shipment-modal"') === 1 && substr_count($html, 'data-action="qr"') === 1
			&& !str_contains($html, '00  1234'), 'Sdílený modal bez výdejního kódu.');
		$document = new DOMDocument;
		$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($document);
		$buttons = $xpath->query('//button[@data-bs-target="#shipment-modal" and @data-reference="QR-TEST"]');
		Assert::same(3, $buttons->length, 'QR, převzetí i smazání předávají číslo vybrané zásilky.');
		$logo = $xpath->evaluate('string(//article[.//button[@data-reference="QR-TEST"]]//img/@src)');
		Assert::true(parse_url($logo, PHP_URL_PATH) === '/carriers/zasilkovna.svg' && preg_match('/[?&]v=\d+/', $logo), 'Verzované logo přes Nette Assets.');
		foreach ($buttons as $button) {
			Assert::true($button->getAttribute('data-description') === $shipments->owned($owner, $qrId)->getDescription()
				&& $button->getAttribute('data-carrier-icon') === $logo,
				'Popis a logo vybrané zásilky v modalu.');
		}
	}
	$qrUrl = $qrDetail . '/pickup-qr';
	Assert::true(str_contains($browser->request(null, $qrUrl)[0], '405'), 'QR vyžaduje POST.');
	Assert::true(str_contains($browser->request([], $qrUrl, 'cross-site')[0], '403'), 'QR vyžaduje CSRF.');
	$foreignQr = $service->save($otherOwner, null, $qrFields);
	foreach (['/shipments/' . $foreignQr . '/pickup-qr', $detail . '/pickup-qr'] as $url) {
		Assert::true(str_contains($browser->request([], $url)[0], '404'), 'QR jen pro vlastníka a podporovaného dopravce.');
	}
	[$status, $body] = $browser->request([], $qrUrl);
	$qr = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
	Assert::true(str_contains($status, '200') && $qr['code'] === '00  1234'
		&& str_contains($qr['image'], '<svg'), 'Čitelný PIN a SVG obrázek.');
	$renderer = new DuckTracking\Presentation\Accessory\QrRenderer();
	$expectedSvg = $renderer->render('00  1234');
	Assert::same($expectedSvg, $qr['image'], 'QR odpovídá obsahu a korekci M podle předlohy.');
	$service->receive($owner, $qrId);
	Assert::true(str_contains($browser->request([], $qrUrl)[0], '404') && !str_contains($browser->request(null, $qrDetail)[1], 'data-action="qr"'),
		'Po převzetí již QR není dostupné.');
});
