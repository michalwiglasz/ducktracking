<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use Nette\Utils\Strings;

final class PickupCredentialService
{
	public function __construct(private PickupCredentialRepository $credentials, private string $key) {}

	public function save(int $owner, int $id, string $pin): void
	{
		$this->store($owner, $id, $pin, 'manual', new \DateTimeImmutable);
	}

	public function saveFromEmail(int $owner, int $id, string $pin, \DateTimeImmutable $at): void
	{
		if (!$this->credentials->isManual($owner, $id)) {
			$this->store($owner, $id, $pin, 'email', $at);
		}
	}

	private function store(int $owner, int $id, string $pin, string $source, \DateTimeImmutable $at): void
	{
		$nonce = random_bytes(24);
		$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pin, (string) $id, $nonce, $this->key);
		$this->credentials->store($owner, $id, Strings::replace($pin, '/[^ ]/s', '*', utf8: true), $cipher, $nonce, $source, $at);
	}

	public function reveal(int $owner, int $id): string
	{
		$row = $this->credentials->findActive($owner, $id);
		if (!$row) {
			throw new DomainException('Výdejní kód není dostupný.');
		}
		return $this->decrypt($id, $row->ciphertext, $row->nonce);
	}

	/** @return array<int, string> */
	public function activeForOwner(int $owner): array
	{
		$pins = [];
		foreach ($this->credentials->activeForOwner($owner) as $row) {
			$pins[$row->shipmentId] = $this->decrypt($row->shipmentId, $row->ciphertext, $row->nonce);
		}
		return $pins;
	}

	public function purgeExpired(): void
	{
		$this->credentials->purgeExpired();
	}

	public function expireAt(int $owner, int $id, \DateTimeImmutable $until): void
	{
		$this->credentials->expireAt($owner, $id, $until);
	}

	private function decrypt(int $id, string $ciphertext, string $nonce): string
	{
		$pin = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, (string) $id, $nonce, $this->key);
		return $pin === false ? throw new \RuntimeException('Nelze načíst výdejní kód.') : $pin;
	}

}
