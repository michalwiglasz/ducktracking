<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DOMDocument;
use DOMXPath;
use ZBateson\MailMimeParser\Header\{AddressHeader, DateHeader};
use ZBateson\MailMimeParser\MailMimeParser;

final class MimeDecoder implements EmailDecoder
{
    public function decode(string $eml): ?EmailMessage
    {
        $message = (new MailMimeParser)->parse($eml, false);
        $attached = $message->getAllPartsByMimeType('message/rfc822');
        if ($attached) {
            if (count($attached) !== 1 || !($original = $attached[0]->getContent())) {
                return null;
            }
            $message = (new MailMimeParser)->parse($original, false);
            if ($message->getAllPartsByMimeType('message/rfc822')) {
                return null;
            }
        }
        $from = $message->getHeader('From');
        $date = $message->getHeader('Date');
        $text = $message->getTextContent() ?? '';
        $links = [];
        if ($html = $message->getHtmlContent()) {
            $html = preg_replace('~(<br\b[^>]*>|</(?:div|p|tr)>)[\t ]*\r?\n?~i', "$1\n", $html);
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            foreach ($xpath->query('//body//a[@href]') as $anchor) {
                $caption = trim(preg_replace('/\s+/u', ' ', $anchor->textContent));
                if ($caption !== '') {
                    $links[$anchor->getAttribute('href')] = $caption;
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
        $subject = trim($message->getHeaderValue('Subject') ?? '');
        if (preg_match('/^(?:fw|fwd|přeposláno):/iu', $subject)) {
            return InlineForward::decode(str_replace(["\r\n", "\r"], "\n", $text));
        }
        return new EmailMessage(
            $from instanceof AddressHeader && count($from->getAddresses()) === 1 ? strtolower($from->getEmail() ?? '') : '',
            $subject,
            $date instanceof DateHeader ? $date->getDateTimeImmutable() : null,
            trim(preg_replace('/\s+/u', ' ', $text) ?? ''),
            $links,
        );
    }
}
