<?php
declare(strict_types=1);

namespace DuckTracking\Presentation;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\FetchSite;
use Nette\Utils\Html;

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
        $wrappers['pair']['container'] = 'div class="mb-3 row"';
        $wrappers['label']['container'] = 'div class="col-sm-3 col-form-label"';
        $wrappers['control']['container'] = 'div class=col-sm-9';
        $wrappers['control']['description'] = 'span class=form-text';
        $wrappers['control']['errorcontainer'] = 'span class=invalid-feedback';
        $wrappers['control']['.error'] = 'is-invalid';
        $wrappers['error']['container'] = 'div class="alert alert-danger"';

        $form->onRender[] = static function (Form $form): void {
            $usedPrimary = false;
            foreach ($form->getControls() as $control) {
                $type = $control->getOption('type');
                if ($type === 'button') {
                    $control->getControlPrototype()->addClass(empty($usedPrimary) ? 'btn btn-primary' : 'btn btn-secondary');
                    $usedPrimary = true;

                } elseif (in_array($type, ['text', 'textarea', 'select', 'datetime', 'file'], true)) {
                    $control->getControlPrototype()->addClass('form-control');

                } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                    if ($control instanceof Nette\Forms\Controls\Checkbox) {
                        $control->getLabelPrototype()->addClass('form-check-label');
                    } else {
                        $control->getItemLabelPrototype()->addClass('form-check-label');
                    }
                    $control->getControlPrototype()->addClass('form-check-input');
                    $control->getContainerPrototype()->setName('div')->addClass('form-check');

                } elseif ($type === 'color') {
                    $control->getControlPrototype()->addClass('form-control form-control-color');
                }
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
