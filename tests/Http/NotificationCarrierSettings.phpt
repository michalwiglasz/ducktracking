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
		$dom = DomQuery::fromHtml($page);
		$controls = $dom->find('#frm-preferences fieldset input');
		Assert::same($this->carrierCodes(), array_map(static fn(DomQuery $input): string => (string) $input['value'], $controls));
		Assert::same($this->carrierCodes(), $this->checkedCarriers($page));
		[$logo] = $dom->find('label[for="frm-preferences-enabledCarriers-ppl"] img');
		Assert::contains('/carriers/ppl.svg', (string) $logo['src']);
		Assert::same('', (string) $logo['alt']);
	}

	public function testSavesAndReloadsGlobalChoicesAndCarrierExclusions(): void
	{
		$enabled = array_values(array_diff($this->carrierCodes(), ['ppl']));
		Assert::same(303, $this->submit(['newShipment' => '1', 'enabledCarriers' => $enabled])[0]);
		$preference = $this->preferences->get($this->owner);
		Assert::true($preference->newShipment);
		Assert::false($preference->readyForPickup);
		Assert::same(['ppl'], $preference->disabledCarriers);

		[$status, $page] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		Assert::same($enabled, $this->checkedCarriers($page));
		Assert::same(303, $this->submit(['readyForPickup' => '1', 'enabledCarriers' => $this->carrierCodes()])[0]);
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same([], $preference->disabledCarriers);
	}

	public function testRepeatedSubmissionsSaveCarriersWithoutDuplicates(): void
	{
		$values = ['enabledCarriers' => [...array_diff($this->carrierCodes(), ['ppl']), 'gls']];
		Assert::same(303, $this->submit($values)[0]);
		Assert::same(303, $this->submit($values)[0]);
		Assert::same(['ppl'], $this->preferences->get($this->owner)->disabledCarriers);
	}

	public function testUncheckingEveryCarrierDisablesAllCarriers(): void
	{
		Assert::same(303, $this->submit(['newShipment' => '1'])[0]);
		$disabled = $this->carrierCodes();
		sort($disabled, SORT_STRING);
		Assert::same($disabled, $this->preferences->get($this->owner)->disabledCarriers);
	}

	public function testOutdatedFormDoesNotChangePreferences(): void
	{
		$this->preferences->save($this->owner, false, true, ['gls']);
		[$status, $page] = $this->browser->request([
			'_do' => 'preferences-submit',
			'submit' => 'Uložit nastavení',
			'newShipment' => '1',
			'disabledCarriers' => ['ppl'],
		], self::Url);
		Assert::same(200, $status);
		Assert::contains('Obnov stránku a ulož nastavení znovu.', $page);
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same(['gls'], $preference->disabledCarriers);
	}

	public function testUnknownCarrierDoesNotChangePreferences(): void
	{
		$this->preferences->save($this->owner, false, true, ['gls']);
		[$status, $page] = $this->submit([
			'newShipment' => '1',
			'enabledCarriers' => ['ppl', 'unknown-carrier'],
		]);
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
		$enabled = array_values(array_diff($this->carrierCodes(), ['ppl']));
		Assert::same(303, $this->submit(['owner' => $this->otherOwner, 'enabledCarriers' => $enabled])[0]);
		Assert::same(['ppl'], $this->preferences->get($this->owner)->disabledCarriers);
		$otherPreference = $this->preferences->get($this->otherOwner);
		Assert::true($otherPreference->newShipment);
		Assert::same(['gls'], $otherPreference->disabledCarriers);
	}

	public function testCrossSitePostCannotChangeCarrierPreferences(): void
	{
		$this->preferences->save($this->owner, false, true, ['gls']);
		Assert::same(403, $this->submit(['newShipment' => '1', 'enabledCarriers' => ['ppl']], 'cross-site')[0]);
		$preference = $this->preferences->get($this->owner);
		Assert::false($preference->newShipment);
		Assert::true($preference->readyForPickup);
		Assert::same(['gls'], $preference->disabledCarriers);
	}

	private function submit(array $values, string $site = 'same-origin'): array
	{
		[$status, $page] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		[$catalog] = DomQuery::fromHtml($page)->find('#frm-preferences input[name="carrierCatalog"]');
		return $this->browser->request($values + [
			'_do' => 'preferences-submit',
			'submit' => 'Uložit nastavení',
			'carrierCatalog' => (string) $catalog['value'],
		], self::Url, $site);
	}

	/** @return list<string> */
	private function carrierCodes(): array
	{
		$labels = $this->container->getByType(CarrierRegistry::class)->labels();
		natcasesort($labels);
		return array_keys($labels);
	}

	/** @return list<string> */
	private function checkedCarriers(string $page): array
	{
		$controls = DomQuery::fromHtml($page)->find('#frm-preferences fieldset input[checked]');
		return array_map(static fn(DomQuery $input): string => (string) $input['value'], $controls);
	}
}

(new NotificationCarrierSettingsHttpTest)->run();
