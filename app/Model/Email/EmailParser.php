<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

final class EmailParser
{
    /** @param list<CarrierEmailParser> $parsers */
    public function __construct(private EmailDecoder $decoder, private array $parsers) {}

    public function parse(string $eml): ?ShipmentNotice
    {
        $message = $this->decoder->decode($eml);
        if (!$message) {
            return null;
        }
        foreach ($this->parsers as $parser) {
            if (($notice = $parser->parse($message)) !== null) {
                return $notice;
            }
        }
        return null;
    }
}
