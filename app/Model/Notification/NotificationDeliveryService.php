<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use DuckTracking\Model\Shipment\ShipmentRepository;
use DuckTracking\Model\Shipment\ShipmentStatus;

final class NotificationDeliveryService
{
	private const MAX_ATTEMPTS = 6;
	private const RETRY_DELAYS = [60, 300, 900, 3600, 14400];


	public function __construct(
		private NotificationDeliveryRepository $deliveries,
		private WebPushSubscriptionService $subscriptions,
		private NotificationPreferenceService $preferences,
		private ShipmentRepository $shipments,
		private NotificationPushTransport $transport,
		private NotificationPayloadFactory $payloads,
		private bool $enabled,
		private bool $allowTestDeliveries = false,
	) {}


	public function allowsTestDeliveries(): bool
	{
		return $this->enabled && $this->allowTestDeliveries;
	}


	/** @return list<int> */
	public function enqueueTest(int $owner, int $shipmentId, NotificationKind $kind): array
	{
		if (!$this->allowsTestDeliveries()) {
			return [];
		}
		$this->shipments->owned($owner, $shipmentId);
		return $this->deliveries->enqueue(
			$owner,
			$shipmentId,
			$this->subscriptions->idsForOwner($owner),
			$kind,
			new DateTimeImmutable('+10 minutes'),
			bin2hex(random_bytes(16)),
		);
	}


	/** @return list<int> */
	public function enqueue(int $owner, int $shipmentId, ?ShipmentStatus $before, ShipmentStatus $after, ?DateTimeInterface $pickupUntil): array
	{
		if (!$this->enabled) {
			return [];
		}

		$preference = $this->preferences->get($owner);
		$kind = $this->kindFor($preference, $before, $after, $pickupUntil);
		if ($kind === null) {
			return [];
		}

		$carrierCode = $this->shipments->findCarrierCode($owner, $shipmentId);
		if ($carrierCode === null || !$preference->allowsCarrier($carrierCode)) {
			return [];
		}

		$now = new DateTimeImmutable;
		$expiresAt = $now->modify('+24 hours');
		if ($kind === NotificationKind::ReadyForPickup && $pickupUntil !== null && $pickupUntil < $expiresAt) {
			$expiresAt = DateTimeImmutable::createFromInterface($pickupUntil);
		}
		if ($expiresAt <= $now) {
			return [];
		}

		return $this->deliveries->enqueue($owner, $shipmentId, $this->subscriptions->idsForOwner($owner), $kind, $expiresAt);
	}


	public function dispatch(?array $deliveryIds = null, ?float $deadline = null): NotificationDeliveryReport
	{
		if (!$this->enabled || $deliveryIds === []) {
			return new NotificationDeliveryReport;
		}

		$fastAttempt = $deliveryIds !== null;
		$limit = $fastAttempt ? 3 : 20;
		$deadline = min($deadline ?? INF, microtime(true) + ($fastAttempt ? 2 : 15));
		$ids = $deliveryIds === null ? null : array_values(array_unique(array_filter($deliveryIds, static fn($id) => is_int($id) && $id > 0)));
		if ($ids === []) {
			return new NotificationDeliveryReport;
		}

		if (!$fastAttempt) {
			$this->deliveries->expire(100);
			$this->deliveries->deleteOldFinished(7, 100);
		}

		$sent = $failed = $skipped = 0;
		for ($attempt = 0; $attempt < $limit && microtime(true) + 0.1 < $deadline; $attempt++) {
			$leaseToken = random_bytes(16);
			$delivery = $this->deliveries->claimNext($leaseToken, 30, $ids);
			if ($delivery === null) {
				break;
			}

			$outcome = $this->dispatchOne($delivery, $deadline);
			match ($outcome) {
				NotificationDeliveryState::Sent => $sent++,
				NotificationDeliveryState::Failed => $failed++,
				default => $skipped++,
			};
		}

		return new NotificationDeliveryReport($sent, $failed, $skipped);
	}


	private function dispatchOne(NotificationDelivery $delivery, float $deadline): NotificationDeliveryState
	{
		$now = new DateTimeImmutable;
		if ($delivery->expiresAt <= $now) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Expired, 'expired');
			return NotificationDeliveryState::Expired;
		}

		if ($delivery->isTest && !$this->allowTestDeliveries) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'test_delivery_disabled');
			return NotificationDeliveryState::Disabled;
		}
		$preference = $delivery->isTest ? null : $this->preferences->get($delivery->owner);
		if ($preference !== null && !$this->preferenceAllows($preference, $delivery->kind)) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'preference_disabled');
			return NotificationDeliveryState::Disabled;
		}

		try {
			$shipment = $this->shipments->owned($delivery->owner, $delivery->shipmentId);
		} catch (DomainException) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Expired, 'shipment_missing');
			return NotificationDeliveryState::Expired;
		}
		if ($preference !== null && !$preference->allowsCarrier($shipment->carrier->code)) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'carrier_preference_disabled');
			return NotificationDeliveryState::Disabled;
		}
		if (!$delivery->isTest && $delivery->kind === NotificationKind::ReadyForPickup
			&& !$this->isPickupCurrent($shipment->status, $shipment->pickupUntil, $now)) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'pickup_no_longer_current');
			return NotificationDeliveryState::Disabled;
		}

		try {
			$address = $this->subscriptions->getForDelivery($delivery->owner, $delivery->subscriptionId);
		} catch (DomainException) {
			if (!$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'subscription_invalid')) {
				return NotificationDeliveryState::Pending;
			}
			$this->subscriptions->removeInvalid($delivery->owner, $delivery->subscriptionId);
			return NotificationDeliveryState::Disabled;
		}
		if ($address === null) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'subscription_missing');
			return NotificationDeliveryState::Disabled;
		}

		$remaining = $delivery->expiresAt->getTimestamp() - time();
		if ($remaining <= 0) {
			$this->deliveries->finish($delivery, NotificationDeliveryState::Expired, 'expired');
			return NotificationDeliveryState::Expired;
		}
		$timeLeft = $deadline - microtime(true) - 0.1;
		if ($timeLeft <= 0.1) {
			$this->deliveries->release($delivery);
			return NotificationDeliveryState::Pending;
		}

		$payload = $this->payloads->create($delivery, $shipment, $address->baseUrl)->toJson();
		$timeout = min($timeLeft, 4.0);
		$result = $this->transport->send($address, $payload, min($remaining, 86400), $this->topic($delivery), $timeout);
		return $this->applyTransportResult($delivery, $result, $remaining);
	}


	private function applyTransportResult(NotificationDelivery $delivery, NotificationTransportResult $result, int $remaining): NotificationDeliveryState
	{
		if ($result->outcome === NotificationTransportOutcome::Accepted) {
			return $this->deliveries->finish($delivery, NotificationDeliveryState::Sent, attempted: true)
				? NotificationDeliveryState::Sent
				: NotificationDeliveryState::Pending;
		}
		if ($result->outcome === NotificationTransportOutcome::ExpiredSubscription) {
			if (!$this->deliveries->finish($delivery, NotificationDeliveryState::Disabled, 'subscription_expired', true)) {
				return NotificationDeliveryState::Pending;
			}
			$this->subscriptions->removeInvalid($delivery->owner, $delivery->subscriptionId);
			return NotificationDeliveryState::Disabled;
		}
		if ($result->outcome === NotificationTransportOutcome::PermanentFailure || $delivery->attempts + 1 >= self::MAX_ATTEMPTS) {
			return $this->deliveries->finish($delivery, NotificationDeliveryState::Failed, 'push_rejected', true)
				? NotificationDeliveryState::Failed
				: NotificationDeliveryState::Pending;
		}

		$delay = max(self::RETRY_DELAYS[min($delivery->attempts, array_key_last(self::RETRY_DELAYS))], $result->retryAfter ?? 0);
		if ($delay >= $remaining) {
			return $this->deliveries->finish($delivery, NotificationDeliveryState::Expired, 'retry_after_expiry', true)
				? NotificationDeliveryState::Expired
				: NotificationDeliveryState::Pending;
		}
		$this->deliveries->retry($delivery, $delay, 'temporary_push_error');
		return NotificationDeliveryState::Pending;
	}


	private function kindFor(NotificationPreference $preference, ?ShipmentStatus $before, ShipmentStatus $after, ?DateTimeInterface $pickupUntil): ?NotificationKind
	{
		if ($before === null) {
			if ($after === ShipmentStatus::ReadyForPickup && $preference->readyForPickup && ($pickupUntil === null || $pickupUntil > new DateTimeImmutable)) {
				return NotificationKind::ReadyForPickup;
			}
			return $preference->newShipment ? NotificationKind::NewShipment : null;
		}
		if ($before !== ShipmentStatus::ReadyForPickup && $after === ShipmentStatus::ReadyForPickup
			&& $preference->readyForPickup && ($pickupUntil === null || $pickupUntil > new DateTimeImmutable)) {
			return NotificationKind::ReadyForPickup;
		}
		return null;
	}


	private function preferenceAllows(NotificationPreference $preference, NotificationKind $kind): bool
	{
		return match ($kind) {
			NotificationKind::NewShipment => $preference->newShipment,
			NotificationKind::ReadyForPickup => $preference->readyForPickup,
		};
	}


	private function isPickupCurrent(ShipmentStatus $status, ?DateTimeInterface $pickupUntil, DateTimeImmutable $now): bool
	{
		return $status === ShipmentStatus::ReadyForPickup && ($pickupUntil === null || $pickupUntil > $now);
	}


	private function topic(NotificationDelivery $delivery): string
	{
		return $this->payloads->tagFor($delivery);
	}
}
