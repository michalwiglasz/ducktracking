<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DomainException;
use DuckTracking\Model\Carrier\CarrierRegistry;

final class NotificationPreferenceService
{
	public function __construct(
		private NotificationPreferenceRepository $preferences,
		private CarrierRegistry $carriers,
	) {
	}


	public function get(int $owner): NotificationPreference
	{
		return $this->preferences->findForOwner($owner)
			?? new NotificationPreference($owner, false, false);
	}


	/** @param list<string>|null $disabledCarriers */
	public function save(int $owner, bool $newShipment, bool $readyForPickup, ?array $disabledCarriers = null): void
	{
		if ($disabledCarriers !== null) {
			foreach ($disabledCarriers as $carrierCode) {
				if (!is_string($carrierCode)) {
					throw new DomainException('Neznámý dopravce.');
				}
				$this->carriers->get($carrierCode);
			}
			$disabledCarriers = array_unique($disabledCarriers);
			sort($disabledCarriers, SORT_STRING);
		}
		$this->preferences->save($owner, $newShipment, $readyForPickup, $disabledCarriers);
	}
}
