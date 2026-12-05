<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Mail;

use DomainException;
use DuckTracking\Model\Email\Inbound\MailboxSettings;
use DuckTracking\Model\Email\Inbound\AllowedForwarders;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class MailPresenter extends BasePresenter
{
	public function __construct(private AllowedForwarders $forwarders, private MailboxSettings $mailboxes)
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
		$owner = (int) $this->getUser()->getId();
		$this->template->mailboxes = $this->mailboxes->active($owner);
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


	protected function createComponentMailbox(): Form
	{
		$form = $this->form();
		$form->addText('host', 'Server IMAP')->setDefaultValue('imap.seznam.cz')->setRequired();
		$form->addText('username', 'Přihlašovací jméno schránky')->setRequired();
		$form->addPassword('password', 'Heslo pro poštovní aplikaci')->setRequired();
		$form->addText('folder', 'Složka')->setDefaultValue('INBOX')->setRequired();
		$form->addEmail('forwarder', 'Adresa přeposílatele povoleného ve schránce')->setRequired();
		$this->addSubmitButton($form, 'Uložit schránku', 'envelope');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			try {
				$this->mailboxes->save((int) $this->getUser()->getId(), $values->host, $values->username, $values->password, $values->folder, $values->forwarder);
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('default');
		};
		return $form;
	}


	public function actionDisable(int $id): void
	{
		$this->requirePost();
		$this->mailboxes->disable((int) $this->getUser()->getId(), $id);
		$this->redirect('default');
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
