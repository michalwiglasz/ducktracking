<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Cron;

use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;

final class CronPresenter extends Presenter
{
	public function __construct(private ImapImportRunner $runner, private string $cronToken)
	{
	}


	public function actionImport(): void
	{
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->getHttpResponse()->setHeader('Content-Type', 'text/plain; charset=UTF-8');
		if (!$this->getHttpRequest()->isMethod('GET')) {
			$this->error('Method not allowed', 405);
		}
		$token = $this->getHttpRequest()->getQuery('token');
		if (!is_string($token) || $this->cronToken === '' || !hash_equals($this->cronToken, $token)) {
			$this->error('Forbidden', 403);
		}
		try {
			$count = $this->runner->run();
		} catch (\Throwable) {
			$this->getHttpResponse()->setCode(503);
			$this->sendResponse(new TextResponse("Import selhal.\n"));
		}
		if ($count === null) {
			$this->getHttpResponse()->setCode(204);
			$this->terminate();
		}
		$this->sendResponse(new TextResponse("Zpracováno zpráv: $count\n"));
	}
}
