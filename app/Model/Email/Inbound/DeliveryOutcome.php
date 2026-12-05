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
}
