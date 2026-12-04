<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DOMDocument;
use DOMXPath;
use ZBateson\MailMimeParser\Header\{AddressHeader, DateHeader};
use ZBateson\MailMimeParser\MailMimeParser;

final class MimeDecoder implements EmailDecoder
{
    public function decode(string $eml): EmailMessage
    {
        $message = (new MailMimeParser)->parse($eml, false);
        $from = $message->getHeader('From');
        $date = $message->getHeader('Date');
        $text = $message->getTextContent() ?? '';
        if (trim($text) === '' && ($html = $message->getHtmlContent())) {
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $nodes = (new DOMXPath($document))->query('//body//text()[not(ancestor::script or ancestor::style)]');
            $parts = [];
            foreach ($nodes as $node) {
                $parts[] = $node->nodeValue;
            }
            $text = implode(' ', $parts);
        }
        return new EmailMessage(
            $from instanceof AddressHeader && count($from->getAddresses()) === 1 ? strtolower($from->getEmail() ?? '') : '',
            trim($message->getHeaderValue('Subject') ?? ''),
            $date instanceof DateHeader ? $date->getDateTimeImmutable() : null,
            trim(preg_replace('/\s+/u', ' ', $text) ?? ''),
        );
    }
}
