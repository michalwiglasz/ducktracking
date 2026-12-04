<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Sign;

use DuckTracking\Model\Security\Accounts;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class SignPresenter extends BasePresenter
{
    public function __construct(private Accounts $accounts) {}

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
            $this->getSession('forms')->remove('csrf');
            $this->redirect('Shipment:default');
        };
        return $form;
    }

    public function actionOut(): void
    {
        $this->requirePost();
        $this->getUser()->logout(true);
        $this->getSession()->destroy();
        $this->redirect('Sign:default');
    }
}
