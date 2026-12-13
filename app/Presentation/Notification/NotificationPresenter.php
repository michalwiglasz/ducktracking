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
use Nette\Utils\Json;
use Nette\Utils\JsonException;

final class NotificationPresenter extends BasePresenter
{
	private const MaxPayloadBytes = 16_384;

	public function __construct(
		private NotificationPreferenceService $preferences,
		private WebPushSubscriptionService $subscriptions,
		private NotificationTestService $testNotifications,
		private WebPushBrowserCookie $browserCookie,
		private CarrierRegistry $carriers,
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
		$disabledCarriers = $form->addCheckboxList('disabledCarriers', 'Vypnout oznámení pro', $carrierLabels);
		$this->addSubmitButton($form, 'Uložit nastavení', 'check-lg');
		$owner = (int) $this->getUser()->getId();
		$preference = $this->preferences->get($owner);
		$form->setDefaults([
			'newShipment' => $preference->newShipment,
			'readyForPickup' => $preference->readyForPickup,
			'disabledCarriers' => array_values(array_intersect($preference->disabledCarriers, array_keys($carrierLabels))),
		]);
		$form->onValidate[] = static function (Form $form) use ($disabledCarriers): void {
			if ($disabledCarriers->getRawValue() !== $disabledCarriers->getValue()) {
				$form->addError('Některé volby dopravců už nejsou dostupné. Zkontroluj výběr a ulož nastavení znovu.');
			}
		};
		$form->onSuccess[] = function (Form $form, \stdClass $values) use ($owner): void {
			$this->preferences->save($owner, $values->newShipment, $values->readyForPickup, $values->disabledCarriers);
			$this->flashMessage('Nastavení oznámení bylo uloženo.');
			$this->redirect('default');
		};
		return $form;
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
			|| $contentType === null || preg_match('/\Aapplication\/json(?:\s*;|$)/i', $contentType) !== 1) {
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
