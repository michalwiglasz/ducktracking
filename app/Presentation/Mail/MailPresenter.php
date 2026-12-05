<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Mail;

use DomainException;
use DuckTracking\Model\Email\Inbound\AllowedForwarders;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class MailPresenter extends BasePresenter
{
	public function __construct(private AllowedForwarders $forwarders)
	{
	}


	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:default');
		}
	}


	public function renderDefault(): void
	{
		$this->template->addresses = $this->forwarders->addresses((int) $this->getUser()->getId());
	}


	protected function createComponentForwarder(): Form
	{
		$form = $this->form();
		$form->addEmail('address', 'E-mailová adresa')->setRequired()->setMaxLength(254)->setHtmlAttribute('autocomplete', 'email');
		$this->addSubmitButton($form, 'Povolit adresu', 'plus-lg');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			try {
				$this->forwarders->add((int) $this->getUser()->getId(), $values->address);
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('default');
		};
		return $form;
	}


	public function actionRemove(): void
	{
		$this->requirePost();
		$address = $this->getHttpRequest()->getPost('address');
		if (!is_string($address)) {
			$this->error('Chybí adresa.', 400);
		}
		$this->forwarders->remove((int) $this->getUser()->getId(), $address);
		$this->redirect('default');
	}
}
