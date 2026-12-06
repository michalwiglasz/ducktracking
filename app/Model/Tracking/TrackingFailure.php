<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

final class TrackingFailure extends \RuntimeException
{
	public function __construct(string $reason, public readonly ?int $retryAt = null)
	{
		parent::__construct($reason);
	}
}
