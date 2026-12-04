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
        public array $links = [],
    ) {}

    /** Returns a field only if every occurrence agrees. */
    public function field(string $pattern): ?string
    {
        preg_match_all($pattern, $this->text, $matches);
        $values = array_unique(array_map('trim', $matches[1]));
        return count($values) === 1 ? reset($values) : null;
    }

    public function utcDate(): ?\DateTimeImmutable
    {
        return $this->sentAt?->setTimezone(new \DateTimeZone('UTC'));
    }
}
