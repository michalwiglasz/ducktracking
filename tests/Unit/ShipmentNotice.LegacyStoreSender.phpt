<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\ShipmentNotice;
use DuckTracking\Model\Shipment\ShipmentStatus;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class LegacyStoreSenderTest extends Tester\TestCase
{
	/** @dataProvider legacyKeys */
	public function testStoreNoticeKeepsItsOriginalEventKey(string $carrier, string $key): void
	{
		$notice = new ShipmentNotice($carrier, null, ShipmentStatus::ReadyForPickup, 'pickup_ready',
			new DateTimeImmutable('2027-01-02T10:00:00Z'), orderReference: '000042');
		Assert::same($key, bin2hex($notice->eventKey('test')));
	}

	protected function legacyKeys(): array
	{
		return [
			['datart', 'b0e62f99748eee2e12b34f7b3045ba3aba17f044e29949c50a0c9fec24f5f990'],
			['luxor', '663c1d18edcb1d4c62aee6aa1c59a7c20fce04e013806b8eb9eda4c3ef12cde0'],
			['martinus', '6fbb7ef6809c94b6e06edd3bd00c2b5c9820dfa061086382931819549abebe5f'],
			['penerini', 'dc69015434ade1a1ac2ea46038787dbf3d34bd3d51a2074c6305655390d8430e'],
			['vase-krmivo', '94acb52c363391b3ebcbf611892de44c753e7fe4680e1084531c81f523b6cd51'],
		];
	}
}

(new LegacyStoreSenderTest)->run();
