<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use Nette\Database\Connection;

final class MailboxRepository
{
	public function __construct(private Connection $db) {}

	public function setEnabled(int $owner, int $id, bool $enabled): void
	{
		$this->db->query('UPDATE mailboxes SET enabled=? WHERE user_id=? AND id=?', $enabled, $owner, $id);
	}


	public function delete(int $owner, int $id): void
	{
		$this->db->query('DELETE FROM mailboxes WHERE user_id = ? AND id = ?', $owner, $id);
	}

	public function store(int $owner, string $identity, string $nonce, string $cipher): void
	{
		$this->db->query('INSERT INTO mailboxes (user_id, mailbox_key, nonce, ciphertext) VALUES (?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE nonce=VALUES(nonce), ciphertext=VALUES(ciphertext)', $owner, $identity, $nonce, $cipher);
	}

	public function forOwner(int $owner): array
	{
		return array_map(Mailbox::fromRow(...), $this->db->fetchAll('SELECT * FROM mailboxes WHERE user_id = ? ORDER BY id', $owner));
	}

	public function owned(int $owner, int $id, bool $forUpdate = false): ?Mailbox
	{
		$row = $this->db->fetch('SELECT * FROM mailboxes WHERE user_id=? AND id=?' . ($forUpdate ? ' FOR UPDATE' : ''), $owner, $id);
		return $row ? Mailbox::fromRow($row) : null;
	}

	public function updateCredentials(Mailbox $box, string $nonce, string $cipher): void
	{
		$this->db->query('UPDATE mailboxes SET nonce=?, ciphertext=? WHERE user_id=? AND id=?', $nonce, $cipher, $box->owner, $box->id);
	}

	public function replace(Mailbox $box, string $identity, string $nonce, string $cipher): void
	{
		$this->db->query('INSERT INTO mailboxes (user_id, mailbox_key, nonce, ciphertext, enabled) VALUES (?, ?, ?, ?, ?)',
			$box->owner, $identity, $nonce, $cipher, $box->enabled);
		$this->delete($box->owner, $box->id);
	}

	public function enabledBatch(): array
	{
		return array_map(Mailbox::fromRow(...), $this->db->fetchAll('SELECT * FROM mailboxes WHERE enabled=1 ORDER BY last_attempt_at, id LIMIT 20'));
	}

	public function enabledMailbox(int $owner, int $id): ?Mailbox
	{
		$row = $this->db->fetch('SELECT * FROM mailboxes WHERE enabled=1 AND user_id=? AND id=?', $owner, $id);
		return $row ? Mailbox::fromRow($row) : null;
	}

	public function tryLock(): bool
	{
		return (bool) $this->db->fetchField("SELECT GET_LOCK('ducktracking-imap-import', 0)");
	}

	public function unlock(): void
	{
		$this->db->fetchField("SELECT RELEASE_LOCK('ducktracking-imap-import')");
	}

	public function attempted(Mailbox $box): void
	{
		$this->db->query('UPDATE mailboxes SET last_attempt_at=UTC_TIMESTAMP() WHERE id=? AND user_id=?', $box->id, $box->owner);
	}

	public function succeeded(Mailbox $box): void
	{
		$this->db->query('UPDATE mailboxes SET last_success_at=UTC_TIMESTAMP(), last_error_code=NULL WHERE enabled=1 AND id=? AND user_id=?', $box->id, $box->owner);
	}

	public function failed(Mailbox $box): void
	{
		$this->db->query('UPDATE mailboxes SET last_error_code=? WHERE enabled=1 AND id=? AND user_id=?', 'imap_import_failed', $box->id, $box->owner);
	}

	public function resetCursor(Mailbox $box, int $validity): void
	{
		$this->db->query('UPDATE mailboxes SET uidvalidity=?, last_uid=0 WHERE enabled=1 AND id=? AND user_id=?', $validity, $box->id, $box->owner);
	}

	/** @param callable(): ProcessedMessage $receive */
	public function processUid(Mailbox $box, int $uid, callable $receive): ?ProcessedMessage
	{
		return $this->db->transaction(function () use ($box, $uid, $receive): ?ProcessedMessage {
			if (!$this->db->fetchField('SELECT id FROM mailboxes WHERE enabled=1 AND id=? AND user_id=? FOR UPDATE', $box->id, $box->owner)) {
				return null;
			}
			$result = $receive();
			$this->db->query('UPDATE mailboxes SET last_uid=GREATEST(last_uid, ?) WHERE id=? AND user_id=?', $uid, $box->id, $box->owner);
			return $result;
		});
	}
}
