<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use Nette\Database\Connection;
use RuntimeException;
use Throwable;

final class ImapImportRunner
{
	public function __construct(private Connection $db, private AutomaticEmailImport $import, private MailboxSettings $settings)
	{
	}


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
		$lock = 'ducktracking-imap-import';
		if (!$this->db->fetchField('SELECT GET_LOCK(?, 0)', $lock)) {
			return null;
		}

		$count = 0;
		$failed = false;
		try {
			if ($owner === null) {
				$this->db->query('DELETE FROM shipment_pickup_credentials WHERE expires_at <= UTC_TIMESTAMP() LIMIT 50');
				$boxes = $this->db->fetchAll('SELECT * FROM mailboxes WHERE enabled=1 ORDER BY last_attempt_at, id LIMIT 20');
			} else {
				$boxes = $this->db->fetchAll('SELECT * FROM mailboxes WHERE enabled=1 AND user_id = ? AND id = ?', $owner, $mailboxId);
				if (!$boxes) {
					throw new DomainException('Zapnutá schránka nebyla nalezena.');
				}
			}
			foreach ($boxes as $row) {
				$box = Mailbox::fromRow($row);
				if ($count >= 20 || microtime(true) >= $deadline - 2) {
					break;
				}
				$this->db->query('UPDATE mailboxes SET last_attempt_at=UTC_TIMESTAMP() WHERE id=?', $box->id);
				try {
					$this->poll($box, $count, $deadline);
					$this->db->query('UPDATE mailboxes SET last_success_at=UTC_TIMESTAMP(), last_error_code=NULL WHERE enabled=1 AND id=?', $box->id);
				} catch (Throwable) {
					$failed = true;
					$this->db->query('UPDATE mailboxes SET last_error_code=? WHERE enabled=1 AND id=?', 'imap_import_failed', $box->id);
				}
			}
			if ($failed) {
				throw new RuntimeException('imap_import_failed');
			}
			return $count;
		} finally {
			$this->db->fetchField('SELECT RELEASE_LOCK(?)', $lock);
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
				$this->db->query('UPDATE mailboxes SET uidvalidity=?, last_uid=0 WHERE enabled=1 AND id=?', $validity, $box->id);
			}
			foreach ($client->searchAfter($last) as $uid) {
				if ($count >= 20 || microtime(true) >= $deadline - 2) {
					break;
				}
				$message = $client->fetch($uid);
				$processed = $this->db->transaction(function () use ($box, $profile, $validity, $uid, $message): bool {
					if (!$this->db->fetchField('SELECT id FROM mailboxes WHERE enabled=1 AND id=? AND user_id=? FOR UPDATE', $box->id, $box->owner)) {
						return false;
					}
					$this->import->receive(IncomingEmail::fromImap((int) $box->owner, "$box->id/$validity/$uid",
						$profile['username'], $message->eml, $message->receivedAt, $box->id));
					$this->db->query('UPDATE mailboxes SET last_uid=? WHERE id=?', $uid, $box->id);
					return true;
				});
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
