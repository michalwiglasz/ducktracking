<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

class TrackingHttpClient
{
	public function request(string $url, string $accept, float $deadline, #[\SensitiveParameter] array $headers = [], ?string $body = null): TrackingDocument
	{
		$milliseconds = (int) (($deadline - microtime(true)) * 1000);
		if ($milliseconds < 100) {
			throw new TrackingFailure('deadline');
		}
		$curl = curl_init($url);
		$content = '';
		$retry = null;
		curl_setopt_array($curl, [
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT_MS => min(6000, $milliseconds),
			CURLOPT_CONNECTTIMEOUT_MS => min(2500, $milliseconds),
			CURLOPT_ENCODING => '',
			CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36',
			CURLOPT_HTTPHEADER => ["Accept: $accept", 'Accept-Language: cs-CZ,cs;q=0.9', ...$headers],
			CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retry): int {
				if (stripos($line, 'Retry-After:') === 0) {
					$value = trim(substr($line, 12));
					$retry = ctype_digit($value) ? time() + min((float) $value, 2147483647) : strtotime($value);
				}
				return strlen($line);
			},
			CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$content): int {
				if (strlen($content) + strlen($chunk) > 2_097_152) {
					return 0;
				}
				$content .= $chunk;
				return strlen($chunk);
			},
		]);
		if ($body !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
		}
		$success = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		if ($status !== 200 || !$success) {
			throw new TrackingFailure($status && $status !== 200 ? "http_$status" : 'transport', $retry ? (int) $retry : null);
		}
		$type = strtolower(trim(explode(';', (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE))[0]));
		return new TrackingDocument($content, $type, new \DateTimeImmutable);
	}
}
