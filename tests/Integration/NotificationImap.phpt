<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\{EmailImport, EmailParser};
use DuckTracking\Model\Email\Inbound\{AllowedForwarderService, DeliveryOutcome, ImportedMessageRepository, ImportedMessageService, IncomingEmail, Mailbox, MailboxRepository, MailboxService};
use DuckTracking\Model\Security\UserRepository;
use DuckTracking\Model\Shipment\{PickupCredentialService, ShipmentEventService, ShipmentObservationService, ShipmentRepository};
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/notifications.php';

final class NotificationImapTest extends Tester\TestCase
{
	private Connection $db;
	private int $owner;
	private MailboxRepository $mailboxes;
	private Mailbox $mailbox;
	private EmailImport $email;
	private ImportedMessageService $inbound;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = $container->getByType(Connection::class);
		$this->owner = (new TestAccounts($this->db))->owner;
		$shipments = $container->getByType(ShipmentRepository::class);
		$notifications = notificationsWithTestDevice($container, $this->owner);
		$key = $container->getParameter('secretKey');
		$this->email = new EmailImport(
			$container->getByType(EmailParser::class),
			$this->db,
			$container->getByType(PickupCredentialService::class),
			$shipments,
			$container->getByType(ShipmentEventService::class),
			$container->getByType(ShipmentObservationService::class),
			$notifications,
			$key,
		);
		$forwarders = $container->getByType(AllowedForwarderService::class);
		$forwarders->add($this->owner, 'sender@example.org');
		$this->inbound = new ImportedMessageService(
			$this->db,
			$container->getByType(ImportedMessageRepository::class),
			$container->getByType(UserRepository::class),
			$forwarders,
			$this->email,
			$key,
		);
		$settings = $container->getByType(MailboxService::class);
		$settings->save($this->owner, '127.0.0.1', 'inbox@example.org', 'synthetic-password', 'INBOX');
		$this->mailboxes = $container->getByType(MailboxRepository::class);
		$this->mailbox = $this->mailboxes->enabledMailbox($this->owner, $settings->forOwner($this->owner)[0]->id);
	}


	public function testOnlyCommittedImapResultsReturnDeliveryIds(): void
	{
		$created = $this->mailboxes->processUid($this->mailbox, 1, fn() => $this->inbound->receive($this->notice(1, 'Převzali jsme vaši zásilku')));
		Assert::same(DeliveryOutcome::Created, $created->outcome);
		Assert::count(1, $created->notificationIds);
		Assert::same('new_shipment', $this->db->fetchField('SELECT kind FROM notification_deliveries WHERE user_id=? AND id=?', $this->owner, $created->notificationIds[0]));
		Assert::same(1, $this->mailboxes->enabledMailbox($this->owner, $this->mailbox->id)->lastUid);

		$duplicate = $this->mailboxes->processUid($this->mailbox, 2, fn() => $this->inbound->receive($this->notice(2, 'Převzali jsme vaši zásilku')));
		Assert::same(DeliveryOutcome::Duplicate, $duplicate->outcome);
		Assert::same([], $duplicate->notificationIds);
	}


	public function testPickupTransitionEnqueuesOnlyOnce(): void
	{
		$initial = $this->notice(1, 'Převzali jsme vaši zásilku');
		$this->email->import($this->owner, $initial->eml);
		Assert::same(0, $this->db->fetchField('SELECT COUNT(*) FROM notification_deliveries WHERE user_id=?', $this->owner));

		$ready = $this->inbound->receive($this->notice(2, 'Vaše zásilka na vás čeká ve výdejním místě', day: 2));
		Assert::same(DeliveryOutcome::Updated, $ready->outcome);
		Assert::count(1, $ready->notificationIds);
		Assert::same('ready_for_pickup', $this->db->fetchField('SELECT kind FROM notification_deliveries WHERE id=?', $ready->notificationIds[0]));

		$reminder = $this->inbound->receive($this->notice(3, 'Vaše zásilka na vás stále čeká ve výdejním místě', day: 3));
		Assert::same([], $reminder->notificationIds);
	}


	public function testPickupWithoutNewDeadlineUsesStoredDeadline(): void
	{
		$initial = $this->notice(1, 'Převzali jsme vaši zásilku');
		$shipment = $this->email->import($this->owner, $initial->eml);
		$deadline = new DateTimeImmutable('+1 hour');
		$this->db->query('UPDATE shipments SET pickup_until=? WHERE id=? AND user_id=?', $deadline, $shipment->shipmentId, $this->owner);

		$ready = $this->inbound->receive($this->notice(2, 'Vaše zásilka na vás čeká ve výdejním místě', day: 2));
		Assert::same(DeliveryOutcome::Updated, $ready->outcome);
		Assert::count(1, $ready->notificationIds);
		$delivery = $this->db->fetch('SELECT kind,expires_at FROM notification_deliveries WHERE user_id=? AND id=?', $this->owner, $ready->notificationIds[0]);
		Assert::same('ready_for_pickup', $delivery->kind);
		Assert::same($deadline->getTimestamp(), $delivery->expires_at->getTimestamp());
	}


	public function testRollbackIncludesTheCursorAndNotificationQueue(): void
	{
		Assert::exception(function (): void {
			$this->db->transaction(function (): void {
				$processed = $this->mailboxes->processUid($this->mailbox, 4, fn() => $this->inbound->receive($this->notice(4, 'Vaše zásilka na vás čeká ve výdejním místě')));
				Assert::count(1, $processed->notificationIds);
				Assert::same(4, $this->mailboxes->enabledMailbox($this->owner, $this->mailbox->id)->lastUid);
				throw new RuntimeException('synthetic_rollback');
			});
		}, RuntimeException::class, 'synthetic_rollback');

		Assert::same(0, $this->mailboxes->enabledMailbox($this->owner, $this->mailbox->id)->lastUid);
		Assert::same(0, $this->inbound->countMessages($this->owner));
		Assert::same(0, $this->db->fetchField('SELECT COUNT(*) FROM shipments WHERE user_id=?', $this->owner));
		Assert::same(0, $this->db->fetchField('SELECT COUNT(*) FROM notification_deliveries WHERE user_id=?', $this->owner));
	}


	private function notice(int $uid, string $subject, int $day = 1): IncomingEmail
	{
		$date = (new DateTimeImmutable("2026-06-0$day 10:00:00 UTC"))->format(DATE_RFC2822);
		$eml = "From: support@ppl.cz\r\nTo: sender@example.org\r\nDate: $date\r\n"
			. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0004567";
		return IncomingEmail::fromImap($this->owner, (string) $uid, 'inbox@example.org', $eml, mailboxId: $this->mailbox->id);
	}
}

(new NotificationImapTest)->run();
