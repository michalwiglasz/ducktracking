<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Forward;

// PHP port of Crisp IM SAS email-forward-parser 1.8.5. See LICENSE.
final class EmailForwardParser
{
	private array $rules;

	public function __construct()
	{
		$this->rules = require __DIR__ . '/patterns.php';
	}


	public function parseSubject(string $subject): ?string
	{
		$match = $this->first('subject', $subject);
		return $match ? trim($match[1][0]) : null;
	}


	public function read(string $body, ?string $subject = null, bool $preferEmbeddedSubject = false): array
	{
		$originalSubject = $subject === null ? null : $this->parseSubject($subject);
		if ($subject && $originalSubject === null) {
			return $this->emptyResult(false, null);
		}
		$text = str_replace(["\r\n", "\r", "\u{FEFF}", "\u{00A0}"], ["\n", "\n", '', ' '], $body);
		$separator = $this->first('separator', $text);
		if ($preferEmbeddedSubject) {
			$local = $this->first('local_separator', $text);
			if ($local && (!$separator || $local[0][1] < $separator[0][1])) {
				$separator = $local;
			}
		}
		if ($separator) {
			$start = $separator[0][1] + strlen($separator[0][0]);
		} elseif ($originalSubject !== null && ($from = $this->first('original_from', $text))) {
			$start = $from[0][1];
		} else {
			return $this->emptyResult($originalSubject !== null, $originalSubject);
		}

		$email = trim(preg_replace(['/^(?:>\h*)+/m', '/^ {4}/m'], '', substr($text, $start)));
		$bodyStart = 0;
		foreach (['original_subject', 'original_cc', 'original_to', 'original_reply_to', 'original_date'] as $name) {
			$match = $this->first($name, $email);
			if ($match) {
				$end = $match[0][1] + strlen($match[0][0]);
				if (preg_match('/^\n\h*\n/', substr($email, $end))) {
					$bodyStart = $end;
					break;
				}
			}
		}
		if (!$bodyStart && ($match = $this->first('original_subject', $email) ?: $this->first('original_subject_lax', $email))) {
			$bodyStart = $match[0][1] + strlen($match[0][0]);
		}
		// Apple Mail may put the first body line directly after the last header.
		$offset = 0;
		foreach (explode("\n", $email, 24) as $line) {
			if (trim($line) === '' && $offset > 0) {
				break;
			}
			if (!preg_match('/^\*?[\p{L} -]{1,24}\h*:/u', ltrim($line))) {
				break;
			}
			$offset += strlen($line) + 1;
			if (trim($line) !== '') {
				$bodyStart = max($bodyStart, min(strlen($email), $offset));
			}
		}
		$header = $bodyStart ? substr($email, 0, $bodyStart) : '';
		$info = $this->first('separator_with_information', $separator[0][0] ?? '');
		$from = $this->mailboxes($this->field('from', $header))[0] ?? null;
		if (!$from && isset($info['from_address'])) {
			$from = ['address' => trim($info['from_address'][0]), 'name' => trim($info['from_name'][0])];
		}
		return [
			'forwarded' => true,
			'message' => trim(substr($text, 0, $separator[0][1] ?? $start)),
			'email' => [
				'body' => trim(substr($email, $bodyStart)),
				'from' => $from ?? ['address' => null, 'name' => null],
				'to' => $this->mailboxes($this->field('to', $header)),
				'cc' => $this->mailboxes($this->field('cc', $header)),
				'subject' => $preferEmbeddedSubject ? ($this->field('subject', $header) ?: $originalSubject) : ($originalSubject ?: $this->field('subject', $header)),
				'date' => $this->field('date', $header) ?: (isset($info['date']) ? trim($info['date'][0]) : null),
			],
		];
	}


	private function emptyResult(bool $forwarded, ?string $subject): array
	{
		return ['forwarded' => $forwarded, 'message' => null, 'email' => [
			'from' => [], 'subject' => $subject,
		]];
	}


	private function first(string $name, string $text): array
	{
		$first = [];
		foreach ($this->rules[$name] ?? [] as $pattern) {
			if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) && (!$first || $match[0][1] < $first[0][1])) {
				$first = $match;
				if (!$match[0][1]) {
					break;
				}
			}
		}
		return $first;
	}


	private function field(string $name, string $header): ?string
	{
		$match = $this->first('original_' . $name, $header);
		if (!$match) {
			$remove = match ($name) {
				'to' => ['subject', 'date', 'cc'],
				'cc' => ['subject', 'date'],
				'date' => ['subject'],
				default => [],
			};
			foreach ($remove as $field) {
				$other = $this->first('original_' . $field . '_lax', $header);
				if ($other) {
					$header = substr_replace($header, '', $other[0][1], strlen($other[0][0]));
				}
			}
			$match = $this->first('original_' . $name . '_lax', $header);
		}
		return $match ? trim(end($match)[0]) : null;
	}


	private function mailboxes(?string $value): array
	{
		$result = [];
		while ($value) {
			$match = $this->first('mailbox', $value);
			$address = $match ? trim(end($match)[0]) : $value;
			$name = isset($match[2]) ? (trim($match[1][0]) ?: null) : null;
			$valid = filter_var($address, FILTER_VALIDATE_EMAIL);
			$result[] = ['address' => $valid ?: null, 'name' => $valid ? ($name === $address ? null : $name) : $address];
			$value = $match ? ltrim(substr($value, $match[0][1] + strlen($match[0][0])), " ,;\t\n") : '';
		}
		return $result;
	}
}
