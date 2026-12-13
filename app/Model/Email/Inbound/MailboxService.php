<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use Nette\Database\Connection;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Utils\Strings;

final class MailboxService
{
	public function __construct(private Connection $db, private MailboxRepository $mailboxes, private string $key)
	{
	}


	public function save(int $owner, string $host, string $username, #[\SensitiveParameter] string $password, string $folder): void
	{
		$settings = $this->normalize($host, $username, $folder);
		[$identity, $nonce, $cipher] = $this->encrypt($owner, $settings, $password);
		$this->mailboxes->store($owner, $identity, $nonce, $cipher);
	}


	/** @return array{host: string, username: string, folder: string} */
	public function getFormDefaults(int $owner, int $id): array
	{
		$box = $this->mailboxes->owned($owner, $id) ?? throw new DomainException('Schránka nebyla nalezena.');
		$settings = $this->decrypt($box);
		return ['host' => $settings['host'], 'username' => $settings['username'], 'folder' => $settings['folder']];
	}


	public function edit(int $owner, int $id, string $host, string $username, #[\SensitiveParameter] string $password, string $folder): void
	{
		$settings = $this->normalize($host, $username, $folder);
		try {
			$this->db->transaction(function () use ($owner, $id, $settings, $password): void {
				$box = $this->mailboxes->owned($owner, $id, forUpdate: true) ?? throw new DomainException('Schránka nebyla nalezena.');
				$current = $this->decrypt($box);
				if ($password === '' && ($settings['host'] !== $current['host'] || $settings['username'] !== $current['username'])) {
					throw new DomainException('Při změně serveru nebo e-mailové adresy zadejte heslo.');
				}
				[$identity, $nonce, $cipher] = $this->encrypt($owner, $settings, $password === '' ? $current['password'] : $password);
				if (hash_equals($box->key, $identity)) {
					$this->mailboxes->updateCredentials($box, $nonce, $cipher);
				} else {
					// Message identities include the mailbox ID. A different connection needs its own UID namespace.
					$this->mailboxes->replace($box, $identity, $nonce, $cipher);
				}
			});
		} catch (UniqueConstraintViolationException $e) {
			throw new DomainException('Tuto schránku a složku už máte připojenou.', previous: $e);
		}
	}


	/** @return array{host: string, username: string, folder: string} */
	private function normalize(string $host, string $username, string $folder): array
	{
		$host = strtolower(trim($host));
		$username = trim($username);
		$folder = trim($folder);
		if (strcasecmp($folder, 'INBOX') === 0) {
			$folder = 'INBOX';
		}
		return compact('host', 'username', 'folder');
	}

	/**
	 * @param array{host: string, username: string, folder: string} $settings
	 * @return array{string, string, string}
	 */
	private function encrypt(int $owner, array $settings, #[\SensitiveParameter] string $password): array
	{
		['host' => $host, 'username' => $username, 'folder' => $folder] = $settings;
		if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($host, '.')
			|| !filter_var($username, FILTER_VALIDATE_EMAIL) || strlen($username) > 254 || $password === '' || strlen($password) > 2048
			|| $folder === '' || strlen($folder) > 255 || Strings::match($username . $folder, '/[[:cntrl:]]/') !== null
			|| str_contains($password, "\0")) {
			throw new DomainException('Zkontrolujte server, adresu schránky, heslo a složku.');
		}

		$identity = hash_hmac('sha256', json_encode([$owner, $host, $username, $folder], JSON_THROW_ON_ERROR), $this->key, true);
		$nonce = random_bytes(24);
		$json = json_encode($settings + ['password' => $password], JSON_THROW_ON_ERROR);
		$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($json, "imap:$owner:" . $identity, $nonce, $this->key);
		return [$identity, $nonce, $cipher];
	}


	public function decrypt(Mailbox $box): array
	{
		$json = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($box->ciphertext, "imap:$box->owner:" . $box->key, $box->nonce, $this->key);
		if ($json === false) {
			throw new DomainException('Nelze načíst nastavení schránky.');
		}
		return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
	}


	public function forOwner(int $owner): array
	{
		$result = [];
		foreach ($this->mailboxes->forOwner($owner) as $box) {
			$settings = $this->decrypt($box);
			$result[] = new MailboxSummary($box->id, $box->enabled, $settings['username'] . ' / ' . $settings['folder'], $box->lastErrorCode);
		}
		return $result;
	}


	public function setEnabled(int $owner, int $id, bool $enabled): void
	{
		$this->mailboxes->setEnabled($owner, $id, $enabled);
	}


	public function delete(int $owner, int $id): void
	{
		$this->mailboxes->delete($owner, $id);
	}
}
