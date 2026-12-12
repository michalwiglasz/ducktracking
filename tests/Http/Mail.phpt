<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Přeposílatelé, kontrola odesílatelů a obnova přerušeného importu', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$browser = new Browser($container);
	$browser->login($accounts);

	$makeEmail = static fn(string $subject, string $day) => "From: support@ppl.cz\r\nDate: $day Jun 2026 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "Odesílatel: Test Číslo zásilky: 0004567 PIN pro převzetí zásilky: 0042";
	$ready = $makeEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
	$forwarders = $container->getByType(DuckTracking\Model\Email\Inbound\AllowedForwarderService::class);
	$forwarder = 'test@example.org';
	$forwarders->add($otherOwner, $forwarder);
	[, $mailPage] = $browser->request(null, '/mail');
	$senders = $container->getByType(DuckTracking\Model\Email\EmailParser::class)->supportedSenders();
	Assert::true(in_array('objednavky@martinus.cz', $senders, true) && in_array('do-not-reply@ikea.com', $senders, true)
		&& in_array('information@cm.order.email.ikea.com', $senders, true), 'Seznam obsahuje odesílatele Martinusu a obě adresy IKEA.');
	$mailDocument = new DOMDocument;
	$mailDocument->loadHTML($mailPage, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
	$listed = (new DOMXPath($mailDocument))->query('//ul[@aria-labelledby="notice-senders"]/li');
	Assert::true(array_map(static fn(DOMNode $item) => trim($item->textContent), iterator_to_array($listed)) === $senders,
		'Veřejný seznam adres se shoduje s registrovanými parsery.');
	Assert::notContains($forwarder, $mailPage, 'Seznam přeposílatelů je soukromý.');
	$form = ['_do' => 'forwarder-submit', 'address' => 'test@EXAMPLE.ORG'];
	Assert::true(str_contains($browser->request($form, '/mail', 'cross-site')[0], '403'), 'Přidání adresy ověřuje CSRF.');
	foreach ([1, 2] as $attempt) {
		Assert::true(str_contains($browser->request($form, '/mail')[0], '303'), 'Přidání povolené adresy.');
	}
	Assert::true($forwarders->addresses($owner) === [$forwarder] && str_contains($browser->request(null, '/mail')[1], $forwarder), 'Opakované přidání jedné adresy.');
	$automatic = $container->getByType(DuckTracking\Model\Email\Inbound\ImportedMessageService::class);
	$raw = str_replace('0004567', '0009876', $ready);
	$delivery = static fn(string $id, ?string $sender, string $body, string $source = 'fixture') =>
		new DuckTracking\Model\Email\Inbound\IncomingEmail($owner, $source, $id, $sender, $body);
	$receive = static fn(...$args) => $automatic->receive($delivery(...$args))->value;
	Assert::true($receive('1', null, $raw) === 'sender_denied' && $receive('2', 'other@example.org', $raw) === 'sender_denied',
		'Zpráva s chybějícím či nepovoleným přeposílatelem se odmítne.');
	Assert::same('needs_review', $receive('3', $forwarder, 'unknown'), 'Neznámá šablona.');
	Assert::same('too_large', $receive('4', $forwarder, str_repeat('x', 2097153)), 'Omezení velikosti před parsováním.');
	Assert::exception(function () use ($connection, $receive, $forwarder, $raw): void {
		$connection->transaction(function () use ($receive, $forwarder, $raw): void {
			Assert::same('created', $receive('5', $forwarder, $raw), 'První pokus před výpadkem.');
			throw new LogicException('interrupted');
		});
	}, LogicException::class, 'interrupted');
	Assert::true($receive('5', $forwarder, $raw) === 'created' && $receive('5', $forwarder, $raw) === 'created',
		'Opakování po rollbacku a zopakování již potvrzeného doručení.');
	Assert::same('duplicate', $receive('5', $forwarder, $raw, 'second-source'), 'Stejné avízo z jiného zdroje.');
	$later = str_replace('0004567', '0009876', $makeEmail('Vaši zásilku budeme dnes doručovat', '10'));
	Assert::same('updated', $receive('6', $forwarder, $later), 'Další avízo k téže zásilce.');
	Assert::true(str_contains($browser->request(['address' => $forwarder], '/mail/remove')[0], '303')
		&& $forwarders->addresses($owner) === [] && $forwarders->permits($otherOwner, $forwarder), 'Odebrání adresy jen přihlášeného uživatele.');
	Assert::same('sender_denied', $receive('7', $forwarder, $raw), 'Odebraná adresa se odmítá.');
});
