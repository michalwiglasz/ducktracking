<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Cron;

use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Tracking\TrackingRunner;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;

final class CronPresenter extends Presenter
{
	public function __construct(
		private ImapImportRunner $runner,
		private string $imapCronToken,
		private TrackingRunner $tracking,
		private string $trackingCronToken,
	)
	{
	}


	public function actionImap(string $token): void
	{
		$this->authorize($token, $this->imapCronToken);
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

	public function actionTracking(string $token = ''): void
	{
		$this->authorize($token, $this->trackingCronToken);
		try {
			$result = $this->tracking->run();
		} catch (\Throwable) {
			$this->getHttpResponse()->setCode(503);
			$this->sendResponse(new TextResponse("Kontrola selhala.\n"));
		}
		if ($result === null) {
			$this->getHttpResponse()->setCode(204);
			$this->terminate();
		}
		$this->sendResponse(new TextResponse(sprintf("Zkontrolováno: %d, chyby: %d, přeskočeno: %d.\n", ...array_values($result))));
	}

	private function authorize(string $token, string $expected): void
	{
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->getHttpResponse()->setHeader('Content-Type', 'text/plain; charset=UTF-8');
		if (!$this->getHttpRequest()->isMethod('GET')) {
			$this->error('Method not allowed', 405);
		}
		if (!$token || $expected === '' || !hash_equals($expected, $token)) {
			$this->error('Forbidden', 403);
		}
	}
}
