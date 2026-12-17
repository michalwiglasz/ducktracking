<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\Inbound\{DeliveryOutcome, ImportedMessageRepository, MailboxService};
use Tester\{Assert, DomQuery};

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';
require __DIR__ . '/../Support/email.php';

final class MailTest extends HttpTestCase
{
	public function testHistoryShowsMailboxGroupsTimesAndActions(): void
	{
		$mailboxes = $this->container->getByType(MailboxService::class);
		$history = $this->container->getByType(ImportedMessageRepository::class);
		foreach (['prijem@example.org', 'archiv@example.org'] as $address) {
			$mailboxes->save($this->owner, 'imap.example.org', $address, 'synthetic-password', 'INBOX');
		}
		[$inbox, $archive] = $mailboxes->forOwner($this->owner);
		$shipment = $this->service->save($this->owner, null, pplShipmentFields());
		$metadata = [
			'user_id' => $this->owner,
			'source' => 'imap',
			'received_at' => '2026-12-17 16:10:01',
			'processed_at' => '2026-12-17 16:15:02',
			'from_addresses' => 'dopravce@example.org',
			'to_addresses' => 'prijem@example.org',
		];
		$history->record($metadata + [
			'delivery_key' => random_bytes(32), 'mailbox_id' => $inbox->id,
			'shipment_id' => $shipment, 'subject' => 'Převzali jsme zásilku', 'outcome' => DeliveryOutcome::Created->value,
		]);
		$history->record($metadata + [
			'delivery_key' => random_bytes(32), 'mailbox_id' => $archive->id,
			'subject' => 'Avízo vyžaduje kontrolu', 'outcome' => DeliveryOutcome::NeedsReview->value,
		]);
		$this->browser->login($this->accounts);

		[$status, $html] = $this->browser->request(null, '/settings/mail/history');
		Assert::same(200, $status);
		Assert::contains('dopravce@example.org', $html);
		Assert::contains('17. 12. 2026 17:10:01', $html);
		Assert::contains('17. 12. 2026 17:15:02', $html);
		$page = DomQuery::fromHtml($html);
		$groups = $page->find('section .list-group');
		Assert::count(2, $groups);
		Assert::contains('IMAP · prijem@example.org / INBOX', $html);
		Assert::contains('IMAP · archiv@example.org / INBOX', $html);
		Assert::count(1, $page->find('.badge.text-bg-success'));
		Assert::count(1, $page->find('.badge.text-bg-warning'));
		Assert::count(1, $page->find(".dropdown-menu a[href='/shipments/$shipment']"));
		Assert::count(1, $page->find('.dropdown-menu a[href="/shipments/import"]'));
		Assert::count(1, $page->find('.dropdown-menu a[href="/shipments/add"]'));
	}


	public function testSettingsNavigationAndMailRouteAliases(): void
	{
		$this->browser->login($this->accounts);
		[$status, $page] = $this->browser->request(null, '/settings/mail');
		Assert::same(200, $status);
		Assert::contains('Příjem pošty', $page);
		Assert::same(1, substr_count($page, ' Nastavení</a>'));
		Assert::contains('href="/settings/mail"', $page);
		Assert::notContains('href="/mail"', $page);
		if ($this->container->getParameter('notificationsEnabled')) {
			Assert::contains('href="/settings/notifications"', $page);
		} else {
			Assert::notContains('href="/settings/notifications"', $page);
		}

		[$status] = $this->browser->request(null, '/settings');
		Assert::same(301, $status);
		Assert::contains('/settings/mail', implode("\n", $this->browser->responseHeaders));

		[$status] = $this->browser->request(null, '/mail');
		Assert::same(301, $status);
		Assert::contains('/settings/mail', implode("\n", $this->browser->responseHeaders));
	}


	public function testSupportedSenders(): void
	{
		$this->browser->login($this->accounts);
		[, $mailPage] = $this->browser->request(null, '/settings/mail');
		$expected = [
			['alza', 'sluzebnicek@alza.cz'],
			['balikovna', 'balikovna@balikovna.cz'],
			['datart', 'noreply@datart.cz'],
			['dpd', 'noreply@dpd.cz'],
			['gls', 'noreply@gls-czech.com'],
			['ikea', 'do-not-reply@ikea.com'],
			['ikea', 'information@cm.order.email.ikea.com'],
			['luxor', 'info@luxor.cz', 'Luxor'],
			['martinus', 'objednavky@martinus.cz'],
			['penerini', 'eshop@penerini.cz', 'Penerini'],
			['ppl', 'support@ppl.cz'],
			['vase-krmivo', 'info@vase-krmivo.cz'],
			['zasilkovna', 'noreply@zasilkovna.cz'],
		];
		$mailDocument = new DOMDocument;
		$mailDocument->loadHTML($mailPage, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($mailDocument);
		$listed = $xpath->query('//ul[@aria-labelledby="notice-senders"]/li');
		Assert::count(count($expected), $listed);
		foreach ($expected as $index => $sender) {
			[$carrier, $address] = $sender;
			$item = $listed->item($index);
			Assert::same($address, trim($item->textContent));
			$icons = $item->getElementsByTagName('img');
			if (isset($sender[2]) && $icons->length === 0) {
				Assert::same($sender[2], $xpath->evaluate('string(i[@role="img"]/@aria-label)', $item));
				continue;
			}
			Assert::count(1, $icons);
			Assert::match("~^/carriers/$carrier\.(?:svg|png|jpg)$~", parse_url($icons->item(0)->getAttribute('src'), PHP_URL_PATH));
		}
	}


	public function testCopyAddressesMatchRegisteredSenders(): void
	{
		$this->browser->login($this->accounts);
		[, $page] = $this->browser->request(null, '/settings/mail');
		$document = new DOMDocument;
		$document->loadHTML($page, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new DOMXPath($document);
		Assert::count(1, $xpath->query('//button[@id="copy-notice-addresses"]'));
		Assert::contains('notice-senders.js', $page);
		$addresses = array_column($this->container->getByType(DuckTracking\Model\Email\EmailParser::class)->supportedSenders(), 'address');
		$items = $xpath->query('//*[@data-notice-address]');
		Assert::same($addresses, array_map(static fn(DOMNode $item) => $item->textContent, iterator_to_array($items)));
	}


	public function testDownloadSingleContactWithAllSenders(): void
	{
		$this->browser->login($this->accounts);
		[, $page] = $this->browser->request(null, '/settings/mail');
		$document = new DOMDocument;
		$document->loadHTML($page, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$link = (new DOMXPath($document))->evaluate('string(//a[@download="ducktracking-aviza.vcf"]/@href)');
		$path = parse_url($link, PHP_URL_PATH);
		Assert::same('/settings/mail/contact', $path);

		$addresses = array_column($this->container->getByType(DuckTracking\Model\Email\EmailParser::class)->supportedSenders(), 'address');
		[$status, $card] = $this->browser->request(null, $path);
		Assert::same(200, $status);
		Assert::contains('Content-Disposition: attachment; filename="ducktracking-aviza.vcf"', $this->browser->responseHeaders);
		Assert::contains('Content-Type: text/vcard', implode("\n", $this->browser->responseHeaders));
		Assert::same([
			'BEGIN:VCARD',
			'VERSION:3.0',
			'N:DuckTracking – avíza;;;;',
			'FN:DuckTracking – avíza',
			...array_map(static fn(string $address) => 'EMAIL;TYPE=INTERNET:' . $address, $addresses),
			'END:VCARD',
			'',
		], explode("\r\n", $card));
	}


	public function testManageForwarders(): void
	{
		$this->browser->login($this->accounts);
		$forwarders = $this->container->getByType(DuckTracking\Model\Email\Inbound\AllowedForwarderService::class);
		$forwarder = 'test@example.org';
		$forwarders->add($this->otherOwner, $forwarder);
		[, $mailPage] = $this->browser->request(null, '/settings/mail');
		Assert::notContains($forwarder, $mailPage, 'Seznam přeposílatelů je soukromý.');
		$form = ['_do' => 'forwarder-submit', 'address' => 'test@EXAMPLE.ORG'];
		Assert::same(403, $this->browser->request($form, '/settings/mail', 'cross-site')[0], 'Přidání adresy ověřuje CSRF.');
		foreach ([1, 2] as $attempt) {
			Assert::same(303, $this->browser->request($form, '/settings/mail')[0], 'Přidání povolené adresy.');
		}
		Assert::same([$forwarder], $forwarders->addresses($this->owner));
		Assert::contains($forwarder, $this->browser->request(null, '/settings/mail')[1]);
		Assert::same(303, $this->browser->request(['address' => $forwarder], '/settings/mail/remove')[0]);
		Assert::same([], $forwarders->addresses($this->owner));
		Assert::true($forwarders->permits($this->otherOwner, $forwarder));
	}


	public function testRejectInvalidMail(): void
	{
		$this->browser->login($this->accounts);
		$ready = pplEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
		$forwarders = $this->container->getByType(DuckTracking\Model\Email\Inbound\AllowedForwarderService::class);
		$forwarder = 'test@example.org';
		$forwarders->add($this->owner, $forwarder);
		$automatic = $this->container->getByType(DuckTracking\Model\Email\Inbound\ImportedMessageService::class);
		$raw = str_replace('0004567', '0009876', $ready);
		$delivery = fn(string $id, ?string $sender, string $body, string $source = 'fixture') =>
			new DuckTracking\Model\Email\Inbound\IncomingEmail($this->owner, $source, $id, $sender, $body);
		$receive = static fn(...$args) => $automatic->receive($delivery(...$args))->outcome->value;
		Assert::same('sender_denied', $receive('1', null, $raw));
		Assert::same('sender_denied', $receive('2', 'other@example.org', $raw));
		Assert::same('needs_review', $receive('3', $forwarder, 'unknown'), 'Neznámá šablona.');
		Assert::same('too_large', $receive('4', $forwarder, str_repeat('x', 2097153)), 'Omezení velikosti před parsováním.');
		$this->browser->request(['address' => $forwarder], '/settings/mail/remove');
		Assert::same('sender_denied', $receive('7', $forwarder, $raw), 'Odebraná adresa se odmítá.');
	}


	public function testRetryAfterRollback(): void
	{
		$this->browser->login($this->accounts);
		$ready = pplEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
		$forwarders = $this->container->getByType(DuckTracking\Model\Email\Inbound\AllowedForwarderService::class);
		$forwarder = 'test@example.org';
		$forwarders->add($this->owner, $forwarder);
		$automatic = $this->container->getByType(DuckTracking\Model\Email\Inbound\ImportedMessageService::class);
		$raw = str_replace('0004567', '0009876', $ready);
		$delivery = fn(string $id, ?string $sender, string $body, string $source = 'fixture') =>
			new DuckTracking\Model\Email\Inbound\IncomingEmail($this->owner, $source, $id, $sender, $body);
		$receive = static fn(...$args) => $automatic->receive($delivery(...$args))->outcome->value;
		Assert::exception(function () use ($receive, $forwarder, $raw): void {
			$this->connection->transaction(function () use ($receive, $forwarder, $raw): void {
				Assert::same('created', $receive('5', $forwarder, $raw), 'První pokus před výpadkem.');
				throw new LogicException('interrupted');
			});
		}, LogicException::class, 'interrupted');
		Assert::same('created', $receive('5', $forwarder, $raw));
		Assert::same('created', $receive('5', $forwarder, $raw));
		Assert::same('duplicate', $receive('5', $forwarder, $raw, 'second-source'), 'Stejné avízo z jiného zdroje.');
		$later = str_replace('0004567', '0009876', pplEmail('Vaši zásilku budeme dnes doručovat', '10'));
		Assert::same('updated', $receive('6', $forwarder, $later), 'Další avízo k téže zásilce.');
	}
}

(new MailTest)->run();
