<?php
declare(strict_types=1);

/** @testCase */

use Nette\Utils\Strings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class DatabaseConfigurationTest extends Tester\TestCase
{
	private const Carriers = ['in_store_pickup', 'alza', 'balikovna', 'datart', 'dpd', 'gls', 'ikea', 'luxor', 'martinus', 'penerini', 'ppl', 'vase-krmivo', 'zasilkovna'];

	private Nette\DI\Container $container;


	protected function setUp(): void
	{
		$this->container = developmentContainer();
	}


	public function testReconnectInUtc(): void
	{
		$connection = $this->container->getByType(Nette\Database\Connection::class);
		Assert::same('+00:00', $connection->fetchField('SELECT @@session.time_zone'), 'Databázové spojení musí používat UTC.');
		$connection->query("SET SESSION time_zone = '+02:00'");
		$connection->reconnect();
		Assert::same('+00:00', $connection->fetchField('SELECT @@session.time_zone'), 'Obnovené spojení musí používat UTC.');
	}


	public function testCarrierRegistry(): void
	{
		$registry = $this->container->getByType(DuckTracking\Model\Carrier\CarrierRegistry::class);
		Assert::same(self::Carriers, array_keys($registry->labels()), 'Registrace dopravců a osobního odběru.');
		$dpd = $registry->get('dpd');
		$dpd->validateTrackingUrl($dpd->trackingUrl(null, '00042'));
	}


	public function testStatusEnumMatchesSchema(): void
	{
		$connection = $this->container->getByType(Nette\Database\Connection::class);
		$db = $connection->getPdo();
		$schema = $db->query("SHOW COLUMNS FROM shipments LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
		$states = Strings::matchAll($schema['Type'], "/'([^']+)'/", patternOrder: true);
		Assert::same(array_column(DuckTracking\Model\Shipment\ShipmentStatus::cases(), 'value'), $states[1], 'Stavy PHP a databáze se liší.');
	}
}

(new DatabaseConfigurationTest)->run();
