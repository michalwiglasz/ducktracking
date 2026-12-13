<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use DuckTracking\Model\Notification\NotificationDeliveryService;
use DuckTracking\Model\Shipment\PickupCredentialService;
use RuntimeException;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

final class ImapImportRunner
{
	private const UnlimitedPhpBudget = 18;
	private const PhpExitReserve = 2;
	private const FinishCurrentWorkReserve = 2;


	public function __construct(
		private MailboxRepository $mailboxes,
		private PickupCredentialService $codes,
		private ImportedMessageService $import,
		private MailboxService $settings,
		private NotificationDeliveryService $notifications,
	) {}


	public function run(): ?int
	{
		return $this->runBatch(null, null);
	}


	public function checkMailbox(int $owner, int $mailboxId): ?int
	{
		return $this->runBatch($owner, $mailboxId);
	}


	private function runBatch(?int $owner, ?int $mailboxId): ?int
	{
		$now = microtime(true);
		$phpLimit = (int) ini_get('max_execution_time');
		$requestStarted = min($now, (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $now));
		$deadline = $phpLimit > 0
			? $requestStarted + $phpLimit - self::PhpExitReserve
			: $now + self::UnlimitedPhpBudget;
		if (!$this->mailboxes->tryLock()) {
			return null;
		}

		$count = 0;
		$failed = false;
		$notificationIds = [];
		try {
			if ($owner === null) {
				$this->codes->purgeExpired();
				$boxes = $this->mailboxes->enabledBatch();
			} else {
				$boxes = [$this->mailboxes->enabledMailbox($owner, $mailboxId)
					?? throw new DomainException('Zapnutá schránka nebyla nalezena.')];
			}
			foreach ($boxes as $box) {
				if ($count >= 20 || microtime(true) >= $deadline - self::FinishCurrentWorkReserve) {
					break;
				}
				$this->mailboxes->attempted($box);
				try {
					$this->poll($box, $count, $deadline, $notificationIds);
					$this->mailboxes->succeeded($box);
				} catch (Throwable) {
					$failed = true;
					$this->mailboxes->failed($box);
				}
			}
			if ($failed) {
				throw new RuntimeException('imap_import_failed');
			}
		} finally {
			$this->mailboxes->unlock();
		}
		if ($notificationIds && microtime(true) < $deadline) {
			try {
				$this->notifications->dispatch($notificationIds, $deadline);
			} catch (Throwable) {
				Debugger::log('Immediate notification delivery failed.', ILogger::ERROR);
			}
		}
		return $count;
	}


	/** @param list<int> $notificationIds */
	private function poll(Mailbox $box, int &$count, float $deadline, array &$notificationIds): void
	{
		$profile = $this->settings->decrypt($box);
		$client = new ImapClient($deadline);
		try {
			$client->connect($profile['host'], $profile['username'], $profile['password'], $profile['folder']);
			$validity = $client->getUidValidity();
			$last = (int) $box->lastUid;
			if ((int) $box->uidValidity !== $validity) {
				$last = 0;
				$this->mailboxes->resetCursor($box, $validity);
			}
			foreach ($client->searchAfter($last) as $uid) {
				if ($count >= 20 || microtime(true) >= $deadline - self::FinishCurrentWorkReserve) {
					break;
				}
				$message = $client->fetch($uid);
				$processed = $this->mailboxes->processUid($box, $uid, fn() =>
					$this->import->receive(IncomingEmail::fromImap($box->owner, "$box->id/$validity/$uid",
						$profile['username'], $message->eml, $message->receivedAt, $box->id)));
				if (!$processed) {
					break;
				}
				array_push($notificationIds, ...$processed->notificationIds);
				$count++;
			}
		} finally {
			$client->close();
		}
	}
}
