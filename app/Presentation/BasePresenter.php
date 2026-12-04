<?php
declare(strict_types=1);

namespace DuckTracking\Presentation;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

abstract class BasePresenter extends Presenter
{
    protected function startup(): void
    {
        parent::startup();
        $this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
        $this->getHttpResponse()->setHeader('Referrer-Policy', 'no-referrer');
        $session = $this->getSession('forms');
        $token = $session->get('csrf') ?? bin2hex(random_bytes(32));
        $session->set('csrf', $token);
        $request = $this->getHttpRequest();
        if ($request->isMethod('POST')) {
            $submitted = $request->getPost('csrf');
            if (!is_string($submitted) || !hash_equals($token, $submitted)) {
                $this->error('Platnost formuláře vypršela.', 403);
            }
        }
        $this->template->csrf = $token;
    }

    protected function form(): Form
    {
        $form = new Form;
        $form->addHidden('csrf', $this->getSession('forms')->get('csrf'))->setOmitted();
        return $form;
    }

    protected function requirePost(): void
    {
        if (!$this->getHttpRequest()->isMethod('POST')) {
            $this->error('Tato akce vyžaduje POST.', 405);
        }
    }
}
