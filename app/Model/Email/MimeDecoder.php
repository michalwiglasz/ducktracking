<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DOMDocument;
use DOMXPath;
use Nette\Utils\Strings;
use ZBateson\MailMimeParser\Header\{AddressHeader, DateHeader};
use ZBateson\MailMimeParser\MailMimeParser;

final class MimeDecoder implements EmailDecoder
{
	public function decode(string $eml): ?EmailMessage
	{
		$message = (new MailMimeParser)->parse($eml, false);
		for ($depth = 0; $attached = $message->getAllPartsByMimeType('message/rfc822'); $depth++) {
			if ($depth >= 8 || count($attached) !== 1 || !($original = $attached[0]->getContent())) {
				return null;
			}
			$message = (new MailMimeParser)->parse($original, false);
		}
		$from = $message->getHeader('From');
		$date = $message->getHeader('Date');
		$text = $message->getTextContent() ?? '';
		$links = [];
		if ($html = $message->getHtmlContent()) {
			// Some email templates omit one hyphen from the opening comment marker.
			$html = Strings::replace($html, '~<!-(?!-)[^<>]*-->~');
			$html = Strings::replace($html, '~(<br\b[^>]*>|</(?:div|p|tr)>)[\t ]*\r?\n?~i', "$1\n");
			$document = new DOMDocument;
			$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
			$xpath = new DOMXPath($document);
			foreach ($xpath->query('//body//a[@href]') as $anchor) {
				$href = trim($anchor->getAttribute('href'));
				if (Strings::match($href, '~^(?:x-msg://|#m_)~i') !== null) {
					continue;
				}
				$caption = trim(Strings::replace($anchor->textContent, '/\s+/', ' ', utf8: true));
				if ($caption !== '') {
					$links[$href] = $caption;
				}
			}
			$nodes = $xpath->query('//body//text()[not(ancestor::script or ancestor::style)]');
			$parts = [];
			foreach ($nodes as $node) {
				$parts[] = $node->nodeValue;
			}
			if (trim($text) === '') {
				$text = implode(' ', $parts);
			}
		}
		$text = Strings::replace($text, '~<(?:x-msg://|#m_)[^<>\s]*>~i', ' ', utf8: true);
		$text = str_replace('&nbsp;', ' ', $text);
		$subject = trim($message->getHeaderValue('Subject') ?? '');
		if ((new Forward\EmailForwardParser)->parseSubject($subject) !== null) {
			return InlineForward::decode(str_replace(["\r\n", "\r"], "\n", $text), $subject, $links);
		}
		return new EmailMessage(
			$from instanceof AddressHeader && count($from->getAddresses()) === 1 ? strtolower($from->getEmail() ?? '') : '',
			$subject,
			$date instanceof DateHeader ? $date->getDateTimeImmutable() : null,
			trim(Strings::replace($text, '/\s+/', ' ', utf8: true)),
			$links,
		);
	}
}
