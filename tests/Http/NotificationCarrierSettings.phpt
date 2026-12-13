<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Notification\NotificationPreferenceService;
use Tester\Assert;
use Tester\DomQuery;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class NotificationCarrierSettingsHttpTest extends HttpTestCase
{
	private const Url = '/settings/notifications';
	private NotificationPreferenceService $preferences;


	protected function setUp(): void
	{
		parent::setUp();
		if (!$this->container->getParameter('notificationsEnabled')) {
			$this->skip('Volby dopravců se ověřují se zapnutými oznámeními.');
		}
		$this->preferences = $this->container->getByType(NotificationPreferenceService::class);
		$this->browser->login($this->accounts);
	}

	public function testShowsTheRegisteredCarriersAndStoresInLabelOrder(): void
	{
		[$status, $page] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		$carrierLabels = $this->container->getByType(CarrierRegistry::class)->labels();
		natcasesort($carrierLabels);
		$controls = DomQuery::fromHtml($page)->find('#frm-preferences fieldset input');
		Assert::same(array_keys($carrierLabels), array_map(static fn(DomQuery $input): string => (string) $input['value'], $controls));
		Assert::same([], $this->checkedCarriers($page));
	}

	public function testSavesAndReloadsGlobalChoicesAndCarrierExclusions(): void
	{
		Assert::same(303, $this->submit(['newShipment' => '1', 'disabledCarriers' => ['ppl']]));
		$preference = $this->preferences->get($this->owner);
		Assert::true($preference->newShipment);
		Assert::false($preference->readyForPickup);
		Assert::same(['ppl'], $preference->disabledCarriers);

		[$status, $page] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		Assert::same(['ppl'], $this->checkedCarriers($page));
		Assert::same(303, $this->submit(['readyForPickup' => '1']));
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same([], $preference->disabledCarriers);
	}

	public function testRepeatedSubmissionsSaveCarriersWithoutDuplicates(): void
	{
		$values = ['disabledCarriers' => ['ppl', 'ppl']];
		Assert::same(303, $this->submit($values));
		Assert::same(303, $this->submit($values));
		Assert::same(['ppl'], $this->preferences->get($this->owner)->disabledCarriers);
	}

	public function testUnknownCarrierDoesNotChangePreferences(): void
	{
		$this->preferences->save($this->owner, false, true, ['gls']);
		[$status, $page] = $this->browser->request([
			'_do' => 'preferences-submit',
			'submit' => 'Uložit nastavení',
			'newShipment' => '1',
			'disabledCarriers' => ['ppl', 'unknown-carrier'],
		], self::Url);
		Assert::same(200, $status);
		Assert::contains('Některé volby dopravců už nejsou dostupné.', $page);
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same(['gls'], $preference->disabledCarriers);
	}

	public function testFormCanOnlyChangeTheLoggedInAccountsPreferences(): void
	{
		$this->preferences->save($this->otherOwner, true, false, ['gls']);
		Assert::same(303, $this->submit(['owner' => $this->otherOwner, 'disabledCarriers' => ['ppl']]));
		Assert::same(['ppl'], $this->preferences->get($this->owner)->disabledCarriers);
		$otherPreference = $this->preferences->get($this->otherOwner);
		Assert::true($otherPreference->newShipment);
		Assert::same(['gls'], $otherPreference->disabledCarriers);
	}

	public function testCrossSitePostCannotChangeCarrierPreferences(): void
	{
		$this->preferences->save($this->owner, false, true, ['gls']);
		Assert::same(403, $this->submit(['newShipment' => '1', 'disabledCarriers' => ['ppl']], 'cross-site'));
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same(['gls'], $preference->disabledCarriers);
	}

	private function submit(array $values, string $site = 'same-origin'): int
	{
		[$status] = $this->browser->request($values + ['_do' => 'preferences-submit', 'submit' => 'Uložit nastavení'], self::Url, $site);
		return $status;
	}

	/** @return list<string> */
	private function checkedCarriers(string $page): array
	{
		$controls = DomQuery::fromHtml($page)->find('#frm-preferences fieldset input[checked]');
		return array_map(static fn(DomQuery $input): string => (string) $input['value'], $controls);
	}
}

(new NotificationCarrierSettingsHttpTest)->run();
