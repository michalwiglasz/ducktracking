<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use Nette\Database\Connection;

final class MailboxSettings
{
	public function __construct(private Connection $db, private string $key)
	{
	}


	public function save(int $owner, string $host, string $username, #[\SensitiveParameter] string $password, string $folder): void
	{
		$host = strtolower(trim($host));
		$username = trim($username);
		$folder = trim($folder);
		if (strcasecmp($folder, 'INBOX') === 0) {
			$folder = 'INBOX';
		}
		if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($host, '.')
			|| !filter_var($username, FILTER_VALIDATE_EMAIL) || strlen($username) > 254 || $password === '' || strlen($password) > 2048
			|| $folder === '' || strlen($folder) > 255 || preg_match('/[[:cntrl:]]/', $username . $folder)
			|| str_contains($password, "\0")) {
			throw new DomainException('Zkontrolujte server, adresu schránky, heslo a složku.');
		}

		$identity = hash_hmac('sha256', json_encode([$owner, $host, $username, $folder], JSON_THROW_ON_ERROR), $this->key, true);
		$nonce = random_bytes(24);
		$settings = json_encode(compact('host', 'username', 'password', 'folder'), JSON_THROW_ON_ERROR);
		$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($settings, "imap:$owner:" . $identity, $nonce, $this->key);
		$this->db->query('INSERT INTO mailboxes (user_id, mailbox_key, nonce, ciphertext) VALUES (?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE nonce=VALUES(nonce), ciphertext=VALUES(ciphertext)', $owner, $identity, $nonce, $cipher);
	}


	public function decrypt(\Nette\Database\Row $row): array
	{
		$json = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($row->ciphertext, "imap:$row->user_id:" . $row->mailbox_key, $row->nonce, $this->key);
		if ($json === false) {
			throw new DomainException('Nelze načíst nastavení schránky.');
		}
		return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
	}


	public function forOwner(int $owner): array
	{
		$result = [];
		foreach ($this->db->query('SELECT * FROM mailboxes WHERE user_id = ? ORDER BY id', $owner) as $row) {
			$settings = $this->decrypt($row);
			$result[] = (object) ['id' => $row->id, 'enabled' => (bool) $row->enabled, 'label' => $settings['username'] . ' / ' . $settings['folder'], 'last_error_code' => $row->last_error_code];
		}
		return $result;
	}


	public function setEnabled(int $owner, int $id, bool $enabled): void
	{
		$this->db->query('UPDATE mailboxes SET enabled=? WHERE user_id=? AND id=?', $enabled, $owner, $id);
	}


	public function delete(int $owner, int $id): void
	{
		$this->db->query('DELETE FROM mailboxes WHERE user_id = ? AND id = ?', $owner, $id);
	}
}
