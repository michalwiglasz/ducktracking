<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;

final class AllowedForwarderService
{
	public function __construct(private AllowedForwarderRepository $repository)
	{
	}


	public function addresses(int $owner): array
	{
		return array_column($this->repository->addresses($owner), 'address');
	}


	public function add(int $owner, string $address): void
	{
		$address = $this->normalize($address) ?? throw new DomainException('Zadejte platnou e-mailovou adresu.');
		$this->repository->add(new AllowedForwarder($owner, $address));
	}


	public function remove(int $owner, string $address): void
	{
		$this->repository->remove($owner, $this->normalize($address) ?? '');
	}


	public function permits(int $owner, ?string $address): bool
	{
		$address = $this->normalize($address ?? '');
		return $address !== null && $this->repository->contains($owner, $address);
	}


	private function normalize(string $address): ?string
	{
		$address = trim($address);
		if (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
			return null;
		}

		$domain = strrpos($address, '@') + 1;
		return substr($address, 0, $domain) . strtolower(substr($address, $domain));
	}
}
