<?php
declare(strict_types=1);

use DuckTracking\Model\Carrier\ZasilkovnaTrackingParser;
use DuckTracking\Model\Shipment\{ShipmentEventRepository, ShipmentObservationService, ShipmentRepository, ShipmentService};
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, ShipmentTrackingCheckService};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/notifications.php';
require __DIR__ . '/../Support/tracking.php';

$container = developmentContainer();
// The tracking repository selects from the entire due queue.
$db = temporaryDatabase($container, 'notification_preferences', 'web_push_subscriptions', 'notification_deliveries');
$owner = 1;
$checks = $container->getByType(ShipmentTrackingCheckRepository::class);
$service = new ShipmentTrackingCheckService(
	$db,
	$checks,
	$container->getByType(ShipmentRepository::class),
	$container->getByType(ShipmentEventRepository::class),
	$container->getByType(ShipmentObservationService::class),
	notificationsWithTestDevice($container, $owner),
);
$id = $container->getByType(ShipmentService::class)->save($owner, null, [
	'carrier' => 'zasilkovna', 'tracking_number' => 'Z0123', 'tracking_url' => '', 'order_reference' => '',
	'pin' => '', 'sender' => '', 'label' => '',
]);
$parser = new ZasilkovnaTrackingParser;
$deadline = new DateTimeImmutable('+3 days', new DateTimeZone('Europe/Prague'));
foreach ([$deadline, $deadline, $deadline->modify('+1 day')] as $date) {
	$db->query('UPDATE shipment_tracking_checks SET next_check_at=UTC_TIMESTAMP() WHERE shipment_id=?', $id);
	$check = $checks->next(['zasilkovna']);
	Assert::same($id, $check?->id);
	$document = packeta($date->format('Y-m-d'));
	Assert::true($service->apply($check, $document, $parser->parse($document, 'Z0123')));
}
Assert::same(['ready_for_pickup'], array_column($db->fetchAll('SELECT kind FROM notification_deliveries WHERE user_id=? AND shipment_id=?', $owner, $id), 'kind'));
