<?php
declare(strict_types=1);

use Nette\DI\Container;
use Nette\Utils\Strings;
use Tester\Assert;

final class Browser
{
	// Samostatná loopback adresa pro HTTP testy uvnitř Dockeru.
	private const Address = '127.0.0.2';

	public array $cookies = [];
	public array $responseHeaders = [];

	public function __construct(private Container $container) {}


	public function login(TestAccounts $accounts): void
	{
		$accounts->cleanUpLoginLimitsOnShutdown(self::Address, $this->container->getParameter('secretKey'));
		[$status] = $this->request([
			'_do' => 'login-submit',
			'username' => $accounts->username,
			'password' => $accounts->password,
			'submit' => 'Přihlásit',
		], '/login');
		Assert::same(303, $status);
	}

	/** @return array{int, string} Stavový kód a tělo odpovědi. */
	public function request(?array $data = null, string $url = '/', ?string $site = 'same-origin'): array
	{
		$headers = [];
		if ($data !== null) {
			$headers[] = 'Content-Type: application/x-www-form-urlencoded';
			$headers[] = 'Origin: http://127.0.0.1';
			if ($site !== null) {
				$headers[] = 'Sec-Fetch-Site: ' . $site;
			}
		}

		[$response, $body] = $this->send($url, $headers, $data === null ? null : http_build_query($data));
		return [(int) explode(' ', $response[0])[1], $body];
	}


	/** @return array{int, string} Stavový kód a tělo JSON odpovědi. */
	public function requestJson(array $data, string $url, string $origin = 'http://127.0.0.1', ?string $host = null): array
	{
		$headers = [
			'Content-Type: application/json',
			'Accept: application/json',
			'Origin: ' . $origin,
			'Sec-Fetch-Site: same-origin',
		];
		if ($host !== null) {
			$headers[] = 'Host: ' . $host;
		}
		[$response, $body] = $this->send($url, $headers, json_encode($data, JSON_THROW_ON_ERROR));
		return [(int) explode(' ', $response[0])[1], $body];
	}


	/** @return array{int, string} Stav importu a stránka po přesměrování. */
	public function upload(string $contents, string $filename = 'zprava.eml', string $site = 'same-origin'): array
	{
		$boundary = bin2hex(random_bytes(12));
		$body = "--$boundary\r\nContent-Disposition: form-data; name=\"email\"; filename=\"$filename\"\r\n"
			. "Content-Type: message/rfc822\r\n\r\n$contents\r\n--$boundary--\r\n";
		[$response, $page] = $this->send('/shipments/import', [
			"Sec-Fetch-Site: $site",
			"Content-Type: multipart/form-data; boundary=$boundary",
		], $body);
		foreach ($response as $header) {
			if (str_starts_with($header, 'Location: ')) {
				$location = parse_url(substr($header, strlen('Location: ')));
				[, $page] = $this->request(null, $location['path'] . (isset($location['query']) ? '?' . $location['query'] : ''));
				break;
			}
		}
		return [(int) explode(' ', $response[0])[1], $page];
	}


	private function send(string $url, array $headers, ?string $body): array
	{
		$headers[] = 'Cookie: ' . implode('; ', $this->cookies);
		$context = stream_context_create(['socket' => ['bindto' => self::Address . ':0'], 'http' => [
			'timeout' => 10,
			'method' => $body === null ? 'GET' : 'POST',
			'header' => $headers,
			'content' => $body ?? '',
			'follow_location' => 0,
			'ignore_errors' => true,
		]]);
		$stream = fopen('http://127.0.0.1' . $url, 'rb', false, $context);
		$response = stream_get_meta_data($stream)['wrapper_data'];
		$this->responseHeaders = $response;
		$page = stream_get_contents($stream);
		fclose($stream);
		foreach ($response as $header) {
			if (($match = Strings::match($header, '/^Set-Cookie: ([^=]+)=([^;]*)/i')) !== null) {
				$this->cookies[$match[1]] = $match[1] . '=' . $match[2];
			}
		}
		return [$response, $page];
	}
}
