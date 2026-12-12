<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use JsonException;

final readonly class NotificationPushPayload
{
	public function __construct(
		public string $title,
		public string $body,
		public string $navigate,
		public string $tag,
	) {}


	public function toJson(): string
	{
		try {
			return json_encode([
				'web_push' => 8030,
				'notification' => [
					'title' => $this->title,
					'lang' => 'cs',
					'dir' => 'ltr',
					'body' => $this->body,
					'navigate' => $this->navigate,
					'tag' => $this->tag,
					'silent' => false,
				],
			], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		} catch (JsonException $e) {
			throw new \LogicException('Notification payload could not be encoded.', previous: $e);
		}
	}
}
