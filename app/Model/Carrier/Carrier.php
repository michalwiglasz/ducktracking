<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DomainException;
use DuckTracking\Model\Shipment\Shipment;
use DuckTracking\Presentation\Accessory\QrErrorCorrectionLevel;
use Nette\Http\UrlValidator;
use Nette\Utils\Strings;

abstract class Carrier
{
	public const SupportsPickupQrCode = false;
	public const PickupQrCodeNeedsPickupCode = true;
	public const PickupQrCodeErrorCorrectionLevel = QrErrorCorrectionLevel::L;
	public const UsesPickupWindow = false;
	public const UsesOrderReference = false;
	public const AllowAnyHostInTrackingUrl = false;

	private UrlValidator $urlValidator;

	/** @param list<string> $trackingHosts */
	protected function __construct(
		public readonly string $code,
		public readonly string $label,
		private readonly array $trackingHosts,
		private readonly ?string $trackingPrefix = null,
	) {}

	public function beforeCreate(array $fields): array
	{
		return $fields;
	}

	public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
	{
		if ($provided !== null && $provided !== '') {
			return $provided;
		}
		if ($this->trackingPrefix === null || Strings::match($number ?? '', '/^[A-Za-z0-9][A-Za-z0-9-]*$/D') === null) {
			return null;
		}
		return $this->trackingPrefix . rawurlencode($number);
	}

	final public function pickupQrCodeContents(Shipment $shipment, ?string $pickupCode): ?string
	{
		return $this->pickupQrCodeAvailable($shipment)
			? $this->getPickupQrCodeContents($shipment, $pickupCode)
			: null;
	}

	protected function getPickupQrCodeContents(Shipment $shipment, ?string $pickupCode): ?string
	{
		return $pickupCode;
	}

	public function pickupQrCodeAvailable(Shipment $shipment): bool
	{
		return static::SupportsPickupQrCode && !$shipment->status->isClosed()
			&& (!static::PickupQrCodeNeedsPickupCode || $shipment->hasCode());
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && (!static::UsesOrderReference || $order === '')) {
			throw new DomainException(static::UsesOrderReference ? 'Vyplňte číslo objednávky.' : 'Vyplňte číslo zásilky.');
		}
	}

	final public function manualReferenceField(): string
	{
		return static::UsesOrderReference ? 'order_reference' : 'tracking_number';
	}

	final public function validateTrackingUrl(string $url, bool $checkDns = true): void
	{
		if ($url === '') {
			return;
		}

		if (!static::AllowAnyHostInTrackingUrl && !$this->trackingHosts) {
			throw new DomainException('Tento dopravce nepodporuje odkazy na sledování.');
		}

		if (str_contains($url, '\\')) {
			throw new DomainException('Odkaz nesmí obsahovat zpětné lomítko.');
		}

		$validator = $this->getUrlValidator();
		$isAllowed = $checkDns ? $validator->allows($url) : $validator->allowsWithoutDns($url);
		if (!$isAllowed) {
			throw new DomainException(static::AllowAnyHostInTrackingUrl
				? 'Zadejte platný odkaz.'
				: 'Zadejte platný odkaz na podporovanou doménu dopravce (' . implode(', ', $this->trackingHosts) . ').');
		}
	}

	final public function getTrackingUrlResolvedIPs(string $url): array
	{
		$validator = $this->getUrlValidator();
		return $validator->getResolvedIPs($url);
	}

	private function getUrlValidator(): UrlValidator
	{
		if (!isset($this->urlValidator)) {
			$this->urlValidator = new UrlValidator(
				hostAllowlist: static::AllowAnyHostInTrackingUrl ? null : $this->trackingHosts,
			);
		}
		return $this->urlValidator;
	}
}
