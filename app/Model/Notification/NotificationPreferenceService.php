<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

final class NotificationPreferenceService
{
	public function __construct(private NotificationPreferenceRepository $preferences)
	{
	}


	public function get(int $owner): NotificationPreference
	{
		return $this->preferences->findForOwner($owner)
			?? new NotificationPreference($owner, false, false);
	}


	public function save(int $owner, bool $newShipment, bool $readyForPickup): void
	{
		$this->preferences->save($owner, $newShipment, $readyForPickup);
	}
}
