<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use DuckTracking\Model\Shipment\PickupCredentialService;
use RuntimeException;
use Throwable;

final class ImapImportRunner
{
	public function __construct(
		private MailboxRepository $mailboxes,
		private PickupCredentialService $codes,
		private ImportedMessageService $import,
		private MailboxService $settings,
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
		$deadline = microtime(true) + 18;
		if (!$this->mailboxes->tryLock()) {
			return null;
		}

		$count = 0;
		$failed = false;
		try {
			if ($owner === null) {
				$this->codes->purgeExpired();
				$boxes = $this->mailboxes->enabledBatch();
			} else {
				$boxes = [$this->mailboxes->enabledMailbox($owner, $mailboxId)
					?? throw new DomainException('Zapnutá schránka nebyla nalezena.')];
			}
			foreach ($boxes as $box) {
				if ($count >= 20 || microtime(true) >= $deadline - 2) {
					break;
				}
				$this->mailboxes->attempted($box);
				try {
					$this->poll($box, $count, $deadline);
					$this->mailboxes->succeeded($box);
				} catch (Throwable) {
					$failed = true;
					$this->mailboxes->failed($box);
				}
			}
			if ($failed) {
				throw new RuntimeException('imap_import_failed');
			}
			return $count;
		} finally {
			$this->mailboxes->unlock();
		}
	}


	private function poll(Mailbox $box, int &$count, float $deadline): void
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
				if ($count >= 20 || microtime(true) >= $deadline - 2) {
					break;
				}
				$message = $client->fetch($uid);
				$processed = $this->mailboxes->processUid($box, $uid, fn() =>
					$this->import->receive(IncomingEmail::fromImap($box->owner, "$box->id/$validity/$uid",
						$profile['username'], $message->eml, $message->receivedAt, $box->id)));
				if (!$processed) {
					break;
				}
				$count++;
			}
		} finally {
			$client->close();
		}
	}
}
