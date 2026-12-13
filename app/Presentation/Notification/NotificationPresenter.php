<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Notification;

use DomainException;
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Notification\NotificationPreferenceService;
use DuckTracking\Model\Notification\NotificationTestService;
use DuckTracking\Model\Notification\WebPushSubscriptionService;
use DuckTracking\Model\Notification\WebPushSubscriptionConflict;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;
use Nette\Assets\Registry as AssetRegistry;
use Nette\Utils\Html;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use Nette\Utils\Strings;

final class NotificationPresenter extends BasePresenter
{
	private const MaxPayloadBytes = 16_384;

	public function __construct(
		private NotificationPreferenceService $preferences,
		private WebPushSubscriptionService $subscriptions,
		private NotificationTestService $testNotifications,
		private WebPushBrowserCookie $browserCookie,
		private CarrierRegistry $carriers,
		private AssetRegistry $assets,
		private bool $notificationsEnabled,
		private string $webPushVapidPublicKey,
	) {}

	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:default');
		}
	}


	public function actionDefault(): void
	{
		if (!$this->notificationsEnabled) {
			$this->redirect('Mail:default');
		}
	}

	public function renderDefault(): void
	{
		$owner = (int) $this->getUser()->getId();
		$browserToken = $this->browserCookie->token();
		$this->template->notificationsEnabled = $this->notificationsEnabled;
		$this->template->currentSettingsTab = 'notifications';
		$this->template->vapidPublicKey = $this->webPushVapidPublicKey;
		$this->template->browserRegistered = $browserToken !== null
			&& $this->subscriptions->isRegistered($owner, $browserToken);
		$this->template->registerUrl = $this->link('register');
		$this->template->disconnectUrl = $this->link('disconnect');
		$this->template->basePath = $this->getHttpRequest()->getUrl()->getBasePath();
	}

	protected function createComponentPreferences(): Form
	{
		$form = $this->form();
		$form->addCheckbox('newShipment', 'Nová zásilka');
		$form->addCheckbox('readyForPickup', 'Zásilka je k vyzvednutí');
		$carrierLabels = $this->carriers->labels();
		natcasesort($carrierLabels);
		$carrierCodes = array_keys($carrierLabels);
		$carrierCatalog = hash('sha256', implode("\n", $carrierCodes));
		$catalogField = $form->addHidden('carrierCatalog');
		foreach ($carrierLabels as $code => $label) {
			$carrierLabels[$code] = $this->carrierLabel($code, $label);
		}
		$enabledCarriers = $form->addCheckboxList('enabledCarriers', 'Přijímat oznámení od', $carrierLabels);
		$this->addSubmitButton($form, 'Uložit nastavení', 'check-lg');
		$owner = (int) $this->getUser()->getId();
		$preference = $this->preferences->get($owner);
		$form->setDefaults([
			'newShipment' => $preference->newShipment,
			'readyForPickup' => $preference->readyForPickup,
			'carrierCatalog' => $carrierCatalog,
			'enabledCarriers' => array_values(array_diff($carrierCodes, $preference->disabledCarriers)),
		]);
		$form->onValidate[] = static function (Form $form) use ($enabledCarriers, $catalogField, $carrierCatalog): void {
			if ($catalogField->getValue() !== $carrierCatalog) {
				$form->addError('Seznam dopravců se změnil. Obnov stránku a ulož nastavení znovu.');
			} elseif ($enabledCarriers->getRawValue() !== $enabledCarriers->getValue()) {
				$form->addError('Některé volby dopravců už nejsou dostupné. Zkontroluj výběr a ulož nastavení znovu.');
			}
		};
		$form->onSuccess[] = function (Form $form, \stdClass $values) use ($owner, $carrierCodes): void {
			$disabledCarriers = array_values(array_diff($carrierCodes, $values->enabledCarriers));
			$this->preferences->save($owner, $values->newShipment, $values->readyForPickup, $disabledCarriers);
			$this->flashMessage('Nastavení oznámení bylo uloženo.');
			$this->redirect('default');
		};
		return $form;
	}

	private function carrierLabel(string $code, string $label): Html
	{
		$asset = $this->assets->tryGetAsset(['carriers', $code]);
		$icon = $asset === null
			? Html::el('i', ['class' => 'bi bi-box-seam me-1', 'aria-hidden' => 'true'])
			: Html::el('img', ['class' => 'object-fit-contain me-1', 'src' => $asset->url, 'alt' => '', 'width' => 20, 'height' => 20]);
		return Html::el()->addHtml($icon)->addText($label);
	}

	public function actionRegister(): void
	{
		$this->requirePost();
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		if (!$this->notificationsEnabled || $this->webPushVapidPublicKey === '') {
			$this->error('Oznámení nejsou na tomto serveru zapnutá.', 503);
		}
		$request = $this->getHttpRequest();
		$requestUrl = $request->getUrl();
		$origin = $request->getHeader('Origin');
		if (!$this->browserCookie->canIssue() || $origin === null || strcasecmp($requestUrl->getHostUrl(), $origin) !== 0) {
			$this->error('Registrace zařízení musí proběhnout přes zabezpečené připojení této aplikace.', 403);
		}
		$baseUrl = $requestUrl->getBaseUrl();
		$contentLength = $request->getHeader('Content-Length');
		$contentType = $request->getHeader('Content-Type');
		if (($contentLength !== null && ctype_digit($contentLength) && (int) $contentLength > self::MaxPayloadBytes)
			|| $contentType === null || Strings::match($contentType, '/\Aapplication\/json(?:\s*;|$)/i') === null) {
			$this->error('Registrace zařízení není platná.', 400);
		}
		$body = file_get_contents('php://input', false, null, 0, self::MaxPayloadBytes + 1);
		if ($body === false || strlen($body) > self::MaxPayloadBytes) {
			$this->error('Registrace zařízení není platná.', 400);
		}
		try {
			$payload = Json::decode($body, forceArrays: true);
		} catch (JsonException) {
			$this->error('Registrace zařízení není platná.', 400);
		}
		if (!is_array($payload) || array_is_list($payload)) {
			$this->error('Registrace zařízení není platná.', 400);
		}
		$token = $this->browserCookie->token() ?? bin2hex(random_bytes(32));
		try {
			$this->subscriptions->register((int) $this->getUser()->getId(), $token, $payload, $baseUrl);
			$this->browserCookie->remember($token);
			$this->browserCookie->issue($token);
		} catch (WebPushSubscriptionConflict) {
			$this->getHttpResponse()->setCode(409);
			$this->sendJson(['code' => 'subscription_conflict']);
		} catch (DomainException) {
			$this->error('Toto zařízení se nepodařilo připojit.', 400);
		}
		$this->sendJson(['registered' => true]);
	}

	public function actionDisconnect(): void
	{
		$this->requirePost();
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$owner = (int) $this->getUser()->getId();
		$token = $this->browserCookie->token();
		if ($token !== null) {
			$this->subscriptions->disconnect($owner, $token);
		}
		$this->browserCookie->forget();
		$this->browserCookie->expire();
		$this->sendJson(['registered' => false]);
	}


	public function actionTest(): void
	{
		$this->requirePost();
		if (!$this->notificationsEnabled) {
			$this->error('Oznámení nejsou na tomto serveru zapnutá.', 503);
		}
		$report = $this->testNotifications->send((int) $this->getUser()->getId());
		$total = $report->sent + $report->failed + $report->skipped;
		$this->flashMessage($total === 0
			? 'K účtu zatím není připojené žádné zařízení.'
			: sprintf('Push služba přijala %d z %d zkušebních oznámení. Selhalo %d, přeskočeno %d.', $report->sent, $total, $report->failed, $report->skipped));
		$this->redirect('default');
	}
}
