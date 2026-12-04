<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

final readonly class EmailMessage
{
    public function __construct(
        public string $from,
        public string $subject,
        public ?\DateTimeImmutable $sentAt,
        public string $text,
    ) {}
}
