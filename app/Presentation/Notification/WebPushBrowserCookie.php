<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Notification;

use DuckTracking\Model\Notification\WebPushAddress;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Utils\Strings;

final class WebPushBrowserCookie
{
	private const Name = 'dt_push_browser';

	public function __construct(
		private IRequest $request,
		private IResponse $response,
		private Session $session,
		private bool $allowLocalHttp = false,
	) {}

	public function token(): ?string
	{
		$token = $this->request->getCookie(self::Name);
		if (is_string($token) && Strings::match($token, '/\A[a-f0-9]{64}\z/D') !== null) {
			return $token;
		}

		$token = $this->session->getSection('ducktracking.webpush')->browserToken;
		return is_string($token) && Strings::match($token, '/\A[a-f0-9]{64}\z/D') !== null ? $token : null;
	}

	public function remember(string $token): void
	{
		$this->session->getSection('ducktracking.webpush')->browserToken = $token;
	}

	public function forget(): void
	{
		$this->session->getSection('ducktracking.webpush')->remove();
	}

	public function issue(string $token): void
	{
		if (!$this->canIssue()) {
			throw new \DomainException('Pro připojení oznámení použijte zabezpečené HTTPS připojení.');
		}
		$this->response->setCookie(self::Name, $token, new \DateTimeImmutable('+1 year'), $this->path(), null, $this->request->isSecured(), true, 'Strict');
	}

	public function canIssue(): bool
	{
		return WebPushAddress::isValidBaseUrl($this->request->getUrl()->getBaseUrl(), $this->allowLocalHttp);
	}

	public function expire(): void
	{
		if ($this->canIssue()) {
			$this->response->setCookie(self::Name, '', new \DateTimeImmutable('-1 year'), $this->path(), null, $this->request->isSecured(), true, 'Strict');
		}
	}

	private function path(): string
	{
		return rtrim($this->request->getUrl()->getBasePath(), '/') . '/';
	}
}
