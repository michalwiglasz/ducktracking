<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\Inbound\{AllowedForwarderService, DeliveryOutcome, ImportedMessageService, IncomingEmail, Mailbox, MailboxRepository, MailboxService, ProcessedMessage};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/ShipmentTestCase.php';
require __DIR__ . '/../Support/email.php';

final class ImapReviewTest extends ShipmentTestCase
{
	private const Validity = 7;
	private const Forwarder = 'sender@example.org';
	private ImportedMessageService $import;
	private AllowedForwarderService $forwarders;
	private MailboxRepository $mailboxes;
	private Mailbox $box;


	protected function setUp(): void
	{
		parent::setUp();
		$this->import = $this->container->getByType(ImportedMessageService::class);
		$this->forwarders = $this->container->getByType(AllowedForwarderService::class);
		$this->mailboxes = $this->container->getByType(MailboxRepository::class);
		$this->forwarders->add($this->owner, self::Forwarder);
		$this->box = $this->createMailbox('INBOX');
	}

	public function testReviewCanUpdateExistingHistoryWithoutMovingCursorBack(): void
	{
		Assert::same(DeliveryOutcome::NeedsReview, $this->process($this->box, 3)->outcome);
		Assert::same(DeliveryOutcome::Created, $this->process($this->box, 5, 'Z0000000041')->outcome);

		Assert::same(DeliveryOutcome::NeedsReview, $this->process($this->box, 3, 'Z0000000042')->outcome);
		Assert::same(DeliveryOutcome::Created, $this->process($this->box, 3, 'Z0000000042', retry: true)->outcome);
		Assert::same(DeliveryOutcome::Created, $this->process($this->box, 3, 'Z0000000042', retry: true)->outcome);

		Assert::same(5, $this->mailboxes->enabledMailbox($this->owner, $this->box->id)->lastUid);
		$history = $this->import->getHistory($this->owner, 10, 0);
		Assert::count(2, $history);
		Assert::count(2, array_unique(array_column($history, 'shipmentId')));
		Assert::notContains(null, array_column($history, 'shipmentId'));
		Assert::same([], $this->import->reviewUids($this->box, self::Validity, [3, 5]));
	}

	public function testReviewFindsOnlyAvailableUidsInTheCorrectMailboxAndUidValidity(): void
	{
		$otherBox = $this->createMailbox('Archive');
		$this->process($this->box, 3);
		$this->process($this->box, 5);
		$this->process($otherBox, 7);

		Assert::same([3], $this->import->reviewUids($this->box, self::Validity, [3, 7]));
		Assert::same([], $this->import->reviewUids($this->box, self::Validity + 1, [3, 5, 7]));
	}

	public function testReviewRechecksWhetherTheForwarderIsAllowed(): void
	{
		Assert::same(DeliveryOutcome::NeedsReview, $this->process($this->box, 3)->outcome);
		$this->forwarders->remove($this->owner, self::Forwarder);

		Assert::same(DeliveryOutcome::SenderDenied, $this->process($this->box, 3, 'Z0000000042', retry: true)->outcome);
		Assert::same([], $this->shipments->overview($this->owner));
		Assert::same([], $this->import->reviewUids($this->box, self::Validity, [3]));
	}

	/** @dataProvider cancellationAttempts */
	public function testUnmatchedAlzaCancellationIsIgnored(bool $retry): void
	{
		if ($retry) {
			Assert::same(DeliveryOutcome::NeedsReview, $this->process($this->box, 3)->outcome);
		}
		$cancellation = message('sluzebnicek@alza.cz', 'Zrušení objednávky 000457',
			'000457 Potvrzujeme zrušení objednávky. Potvrzujeme, že je objednávka zrušena.');
		Assert::same(DeliveryOutcome::Ignored, $this->receive($this->box, 3, $cancellation, $retry)->outcome);

		$history = $this->import->getHistory($this->owner, 10, 0);
		Assert::count(1, $history);
		Assert::same(DeliveryOutcome::Ignored, $history[0]->outcome);
		Assert::null($history[0]->shipmentId);
		Assert::same([], $this->import->reviewUids($this->box, self::Validity, [3]));
		Assert::same([], $this->shipments->overview($this->owner));
	}

	protected function cancellationAttempts(): array
	{
		return [
			'first delivery' => [false],
			'retry from review' => [true],
		];
	}

	private function createMailbox(string $folder): Mailbox
	{
		$settings = $this->container->getByType(MailboxService::class);
		$settings->save($this->owner, '127.0.0.1', 'inbox@example.org', 'synthetic-password', $folder);
		$boxes = $this->mailboxes->forOwner($this->owner);
		$box = $boxes[array_key_last($boxes)];
		$this->mailboxes->resetCursor($box, self::Validity);
		return $this->mailboxes->enabledMailbox($this->owner, $box->id);
	}

	private function process(Mailbox $box, int $uid, ?string $tracking = null, bool $retry = false): ProcessedMessage
	{
		return $this->receive($box, $uid,
			message('noreply@zasilkovna.cz', 'Vaše zásilka byla přijata k přepravě', "Číslo zásilky: $tracking"), $retry);
	}

	private function receive(Mailbox $box, int $uid, string $eml, bool $retry): ProcessedMessage
	{
		$eml = 'To: ' . self::Forwarder . "\r\n" . $eml;
		$message = IncomingEmail::fromImap($this->owner, $box->deliveryId(self::Validity, $uid), 'inbox@example.org', $eml, mailboxId: $box->id);
		return $this->mailboxes->processUid($box, $uid, fn() => $this->import->receive($message, retryReview: $retry));
	}
}

(new ImapReviewTest)->run();
