<?php
declare(strict_types=1);

namespace DuckTracking\Presentation;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\FetchSite;

abstract class BasePresenter extends Presenter
{
    protected function startup(): void
    {
        parent::startup();
        $this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
        $this->getHttpResponse()->setHeader('Referrer-Policy', 'no-referrer');
        $request = $this->getHttpRequest();
        if ($request->isMethod('POST') && !$request->isFrom(FetchSite::SameOrigin)) {
            $this->error('Požadavek musí pocházet z této aplikace.', 403);
        }
    }

    protected function form(): Form
    {
        $form = new Form;
        $wrappers = &$form->getRenderer()->wrappers;
        $wrappers['controls']['container'] = null;
        $wrappers['pair']['container'] = 'div class=mb-3';
        $wrappers['label']['container'] = null;
        $wrappers['control']['container'] = null;
        $wrappers['control']['.text'] = 'form-control';
        $wrappers['control']['.password'] = 'form-control';
        $wrappers['control']['.submit'] = 'btn btn-primary';
        $wrappers['control']['.button'] = 'btn btn-secondary';
        $wrappers['control']['.error'] = 'is-invalid';
        $wrappers['control']['errorcontainer'] = 'div class="invalid-feedback d-block"';
        $wrappers['error']['container'] = 'ul class="alert alert-danger ps-5" role=alert';
        $form->onRender[] = static function (Form $form): void {
            $usedPrimarySubmit = false;
            foreach ($form->getControls() as $control) {
                $type = $control->getOption('type');
                if ($type === 'button') {
                    $control->getControlPrototype()->addClass(empty($usedPrimarySubmit) ? 'btn btn-primary' : 'btn btn-secondary');
                    $usedPrimarySubmit = true;
                }
                $control->getLabelPrototype()->addClass('form-label');
            }
        };
        return $form;
    }

    protected function addSubmitButton(Form $form, string $label, string $icon): void
    {
        $caption = \Nette\Utils\Html::el();
        $caption->addHtml(\Nette\Utils\Html::el('i', ['class' => 'bi bi-' . $icon, 'aria-hidden' => 'true']));
        $caption->addText(' ' . $label);
        $form->addSubmit('submit', $caption);
    }

    protected function requirePost(): void
    {
        if (!$this->getHttpRequest()->isMethod('POST')) {
            $this->error('Tato akce vyžaduje POST.', 405);
        }
    }
}
