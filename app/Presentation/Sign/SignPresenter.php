<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Sign;

use DuckTracking\Model\Security\UserService;
use DuckTracking\Model\Notification\WebPushSubscriptionService;
use DuckTracking\Model\Shipment\ShipmentRepository;
use DuckTracking\Presentation\Notification\WebPushBrowserCookie;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;
use DomainException;

final class SignPresenter extends BasePresenter
{
	public function __construct(
		private UserService $accounts,
		private ShipmentRepository $shipments,
		private WebPushSubscriptionService $subscriptions,
		private WebPushBrowserCookie $browserCookie,
	) {}

	public function actionDefault(): void
	{
		if ($this->getUser()->isLoggedIn()) {
			$this->redirect('Shipment:default');
		}
	}

	protected function createComponentLogin(): Form
	{
		$form = $this->form();
		$form->addText('username', 'Jméno')->setRequired()->setMaxLength(80);
		$form->addPassword('password', 'Heslo')->setRequired();
		$this->addSubmitButton($form, 'Přihlásit', 'box-arrow-in-right');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			$identity = $this->accounts->verify($values->username, $values->password, $this->getHttpRequest()->getRemoteAddress() ?? '');
			if (!$identity) {
				$form->addError('Přihlášení se nezdařilo.');
				return;
			}
			$this->getUser()->login($identity);
			$returnTo = $this->getSession('DuckTracking.ShipmentLoginReturn');
			$shipmentId = $returnTo->get('shipmentId');
			$returnTo->remove('shipmentId');
			if (is_int($shipmentId) && $shipmentId > 0) {
				try {
					$this->shipments->owned((int) $this->getUser()->getId(), $shipmentId);
					$this->redirect('Shipment:detail', $shipmentId);
				} catch (DomainException) {
					// Foreign or deleted shipments return to the overview.
				}
			}
			$this->redirect('Shipment:default');
		};
		return $form;
	}

	public function actionOut(): void
	{
		$this->requirePost();
		$owner = (int) $this->getUser()->getId();
		if (($token = $this->browserCookie->token()) !== null) {
			$this->subscriptions->disconnect($owner, $token);
		}
		$this->browserCookie->forget();
		$this->browserCookie->expire();
		$this->getUser()->logout(true);
		$this->getSession()->destroy();
		$this->redirect('Sign:default');
	}
}
