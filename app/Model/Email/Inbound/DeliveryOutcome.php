<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

enum DeliveryOutcome: string
{
	case Created = 'created';
	case Updated = 'updated';
	case Duplicate = 'duplicate';
	case SenderDenied = 'sender_denied';
	case TooLarge = 'too_large';
	case NeedsReview = 'needs_review';
	case Ignored = 'ignored';


	public function getLabel(): string
	{
		return match ($this) {
			self::Created => 'Zásilka přidána',
			self::Updated => 'Zásilka aktualizována',
			self::Duplicate => 'Avízo už bylo zpracováno',
			self::SenderDenied => 'Přeposílatel není povolen',
			self::TooLarge => 'Zpráva překračuje limit velikosti',
			self::NeedsReview => 'Zpráva vyžaduje ruční kontrolu',
			self::Ignored => 'Nerelevantní zpráva',
		};
	}
}
