<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Notification;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;

final class WebPushBrowserCookie
{
	private const Name = 'dt_push_browser';

	public function __construct(private IRequest $request, private IResponse $response, private Session $session) {}

	public function token(): ?string
	{
		$token = $this->request->getCookie(self::Name);
		if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1) {
			return $token;
		}

		$token = $this->session->getSection('ducktracking.webpush')->browserToken;
		return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1 ? $token : null;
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
		$this->assertCanIssue();
		$this->response->setCookie(self::Name, $token, new \DateTimeImmutable('+1 year'), $this->path(), null, true, true, 'Strict');
	}

	public function assertCanIssue(): void
	{
		if (!$this->request->isSecured()) {
			throw new \DomainException('Pro připojení oznámení použijte zabezpečené HTTPS připojení.');
		}
	}

	public function expire(): void
	{
		$this->response->setCookie(self::Name, '', new \DateTimeImmutable('-1 year'), $this->path(), null, true, true, 'Strict');
	}

	private function path(): string
	{
		return rtrim($this->request->getUrl()->getBasePath(), '/') . '/';
	}
}
