<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\Inbound\AllowedForwarderService;
use DuckTracking\Model\Email\Inbound\ImportedMessageService;
use DuckTracking\Model\Email\Inbound\DeliveryOutcome;
use DuckTracking\Model\Email\Inbound\IncomingEmail;
use DuckTracking\Model\Email\Inbound\MailboxService;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/email.php';
require __DIR__ . '/../Support/store-pickups.php';

final class ImportedMessageServiceTest extends Tester\TestCase
{
	public function testPickupDeadlineUsesImapReceiptDate(): void
	{
		$container = developmentContainer();
		$db = $container->getByType(Connection::class);
		$accounts = new TestAccounts($db);
		$owner = $accounts->owner;
		$allowed = 'sender@example.org';
		$container->getByType(AllowedForwarderService::class)->add($owner, $allowed);
		$import = $container->getByType(ImportedMessageService::class);
		$notice = "To: $allowed\r\nReceived: from sender.example.org by mailbox.example.org; Thu, 7 Jan 2027 10:00:00 +0100\r\n"
			. peneriniPickupEmail(ready: true);
		$receivedAt = new DateTimeImmutable('2027-03-24 23:30:00 UTC');
		$message = IncomingEmail::fromImap($owner, 'pickup-deadline', 'test@example.org', $notice, $receivedAt);

		Assert::same(DeliveryOutcome::Created, $import->receive($message)->outcome);
		$shipmentId = $import->getHistory($owner, 1, 0)[0]->shipmentId;
		Assert::same('2027-04-05 21:59:59', $db->fetchField('SELECT pickup_until FROM shipments WHERE id=?', $shipmentId)?->format('Y-m-d H:i:s'));
		Assert::same('2027-04-05 21:59:59', $db->fetchField('SELECT pickup_until FROM shipment_events WHERE shipment_id=?', $shipmentId)?->format('Y-m-d H:i:s'));
	}

	public function testHistoryHeaders(): void
	{
		$container = developmentContainer();
		$db = $container->getByType(Connection::class);
		$accounts = new TestAccounts($db);
		$firstOwner = $accounts->owner;
		$settings = $container->getByType(MailboxService::class);
		$mailbox = 'test@example.org';
		$allowed = 'sender@example.org';
		$container->getByType(AllowedForwarderService::class)->add($firstOwner, $allowed);
		$import = $container->getByType(ImportedMessageService::class);
		$settings->save($firstOwner, '127.0.0.1', $mailbox, 'synthetic-password', 'INBOX');
		$first = $settings->forOwner($firstOwner);
		$subject = 'Připraveno <Test> 12345';
		$eml = "From: Sender <sender@example.org>\r\nTo: one@example.org,\r\n two@example.org\r\nSubject: =?UTF-8?B?"
			. base64_encode($subject) . "?=\r\n\r\nSubject: private body";
		$message = IncomingEmail::fromImap($firstOwner, 'headers', $mailbox, $eml, new DateTimeImmutable('2026-10-25 02:15:00 +0200'), $first[0]->id);
		$import->receive($message);
		$matches = array_filter($import->getHistory($firstOwner, 25, 0), static fn($row) => $row->subject === 'Připraveno <Test> …');
		$entry = array_shift($matches);
		Assert::same($first[0]->id, $entry?->mailboxId);
		Assert::same('2026-10-25 00:15:00', $entry->receivedAt?->format('Y-m-d H:i:s'));
		Assert::same('sender@example.org', $entry->fromAddresses);
		Assert::same('one@example.org, two@example.org', $entry->toAddresses);
	}


	public function testHideSensitiveSubject(): void
	{
		$container = developmentContainer();
		$db = $container->getByType(Connection::class);
		$accounts = new TestAccounts($db);
		$firstOwner = $accounts->owner;
		$mailbox = 'test@example.org';
		$sensitive = IncomingEmail::fromImap($firstOwner, 'pin', $mailbox, "Subject: PIN: SECRET\r\n\r\n");
		Assert::notContains('SECRET', $sensitive->getHistoryHeaders()['subject']);
	}


	public function testShipmentLinksSurviveAsHistory(): void
	{
		$container = developmentContainer();
		$db = $container->getByType(Connection::class);
		$accounts = new TestAccounts($db);
		$firstOwner = $accounts->owner;
		$mailbox = 'test@example.org';
		$allowed = 'sender@example.org';
		$container->getByType(AllowedForwarderService::class)->add($firstOwner, $allowed);
		$import = $container->getByType(ImportedMessageService::class);
		$notice = "From: support@ppl.cz\r\nTo: $allowed\r\nDate: Tue, 9 Jun 2026 10:00:00 +0000\r\n"
			. "Subject: Převzali jsme vaši zásilku\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0004567";
		foreach ([DeliveryOutcome::Created, DeliveryOutcome::Updated, DeliveryOutcome::Duplicate] as $expected) {
			if ($expected === DeliveryOutcome::Updated) {
				$notice = str_replace('Převzali jsme vaši zásilku', 'Vaši zásilku budeme dnes doručovat', $notice);
			}
			Assert::same($expected, $import->receive(IncomingEmail::fromImap($firstOwner, $expected->value, $mailbox, $notice))->outcome);
		}
		$id = $db->fetchField('SELECT id FROM shipments WHERE user_id=? AND tracking_key=?', $firstOwner, '0004567');
		$linked = array_filter($import->getHistory($firstOwner, 25, 0), static fn($entry) => $entry->shipmentId !== null);
		Assert::notNull($id);
		Assert::count(3, $linked);
		Assert::same([$id], array_unique(array_column($linked, 'shipmentId')));
		$db->query('DELETE FROM shipments WHERE user_id=? AND id=?', $firstOwner, $id);
		$history = $import->getHistory($firstOwner, 25, 0);
		Assert::count(3, $history);
		Assert::same([], array_filter(array_column($history, 'shipmentId')));
	}
}

(new ImportedMessageServiceTest)->run();
