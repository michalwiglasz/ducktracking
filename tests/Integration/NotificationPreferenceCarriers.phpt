<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\NotificationPreferenceService;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class NotificationPreferenceCarriersTest extends Tester\TestCase
{
	private NotificationPreferenceService $preferences;
	private TestAccounts $accounts;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->preferences = $container->getByType(NotificationPreferenceService::class);
		$this->accounts = new TestAccounts($container->getByType(Connection::class));
	}

	public function testAllCarriersAreAllowedByDefault(): void
	{
		$owner = $this->accounts->owner;
		Assert::same([], $this->preferences->get($owner)->disabledCarriers);

		$this->preferences->save($owner, true, true);

		Assert::same([], $this->preferences->get($owner)->disabledCarriers);
		Assert::true($this->preferences->get($owner)->allowsCarrier('gls'));
	}

	public function testExclusionsAreSavedForEachOwner(): void
	{
		$this->preferences->save($this->accounts->owner, true, true, ['ppl']);
		$this->preferences->save($this->accounts->other, true, true, ['gls']);

		$preference = $this->preferences->get($this->accounts->owner);
		Assert::same(['ppl'], $preference->disabledCarriers);
		Assert::false($preference->allowsCarrier('ppl'));
		Assert::true($preference->allowsCarrier('gls'));
		Assert::same(['gls'], $this->preferences->get($this->accounts->other)->disabledCarriers);
	}

	public function testGlobalUpdatePreservesExclusions(): void
	{
		$owner = $this->accounts->owner;
		$this->preferences->save($owner, true, false, ['ppl']);
		$this->preferences->save($owner, false, true);

		$preference = $this->preferences->get($owner);
		Assert::same(['ppl'], $preference->disabledCarriers);
		Assert::same(false, $preference->newShipment);
		Assert::same(true, $preference->readyForPickup);
	}

	public function testDuplicateCarrierCodesAreStoredOnceInStableOrder(): void
	{
		$owner = $this->accounts->owner;
		$this->preferences->save($owner, true, true, ['ppl', 'gls', 'ppl']);

		Assert::same(['gls', 'ppl'], $this->preferences->get($owner)->disabledCarriers);
	}

	public function testEmptyListClearsExclusions(): void
	{
		$owner = $this->accounts->owner;
		$this->preferences->save($owner, true, true, ['ppl']);
		$this->preferences->save($owner, true, true, []);

		Assert::same([], $this->preferences->get($owner)->disabledCarriers);
	}

	/** @dataProvider invalidCarriers */
	public function testInvalidCarrierCodesDoNotChangePreferences(array $disabledCarriers): void
	{
		$owner = $this->accounts->owner;
		$this->preferences->save($owner, true, false, ['ppl']);

		Assert::exception(
			fn() => $this->preferences->save($owner, false, true, $disabledCarriers),
			DomainException::class,
			'Neznámý dopravce.',
		);
		$preference = $this->preferences->get($owner);
		Assert::same(['ppl'], $preference->disabledCarriers);
		Assert::same(true, $preference->newShipment);
		Assert::same(false, $preference->readyForPickup);
	}

	protected function invalidCarriers(): array
	{
		return [
			'unknown code' => [['unknown-carrier']],
			'non-string code' => [[1]],
		];
	}
}

(new NotificationPreferenceCarriersTest)->run();
