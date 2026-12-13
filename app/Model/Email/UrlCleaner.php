<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use Nette\Http\Url;
use Nette\Utils\Strings;

final class UrlCleaner
{
	private const TrackingParameters = [
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', // UTM
		'mtm_source', 'mtm_medium', 'mtm_campaign', 'mtm_term', 'mtm_content', // Matomo's equivalents of UTM
		'gclid', 'wbraid', 'gbraid', 'dclid', // Google Ads / DoubleClick
		'fbclid', // Facebook — appended to nearly every outbound link
		'msclkid', // Microsoft Ads
		'twclid', // X (Twitter) Ads
		'ttclid', // TikTok Ads
		'li_fat_id', // LinkedIn
		'igshid', 'igsh', // Instagram share tracking
		'yclid', 'ysclid', // Yandex
		'srsltid', // Google Merchant listings
		'epik', // Pinterest
		'mc_eid', 'mc_cid', // Mailchimp (recipient + campaign)
		'mkt_tok', // Marketo
		'_hsenc', '_hsmi', '__hssc', '__hstc', '__hsfp', // HubSpot
		'vero_id', 'vero_conv', // Vero
		'oly_anon_id', 'oly_enc_id', // Omeda
		'__s', // Drip
		'ml_subscriber', 'ml_subscriber_hash', // MailerLite
		'_bhlid', // Beehiiv
		'vgo_ee', // ActiveCampaign
	];

	/**
	 * Creates a cleaned version of the email message by stripping tracking parameters and Outlook protection from URLs.
	 *
	 * @param EmailMessage $message The email message to clean.
	 * @return EmailMessage The cleaned email message.
	 */
	public static function cleanMessage(EmailMessage $message): EmailMessage
	{
		$cleanedLinks = [];
		foreach ($message->links as $url => $caption) {
			try {
				$cleanedLinks[self::cleanUrl((string) $url)] = $caption;
			} catch (\Nette\InvalidArgumentException) {
				continue;
			}
		}
		return new EmailMessage(
			$message->from,
			$message->subject,
			$message->sentAt,
			$message->text,
			$cleanedLinks,
		);
	}

	public static function cleanUrl(string $url): string
	{
		$parsedUrl = new Url($url);
		$parsedUrl = self::stripOutlookProtection($parsedUrl);
		$parsedUrl = self::stripTrackingParameters($parsedUrl);
		$parsedUrl = self::stripAuthentication($parsedUrl);
		return (string) $parsedUrl;
	}

	/**
	 * Strips Outlook protection from the URL if it is a safelinks.protection.outlook.com link.
	 *
	 * @param Url $url The URL to process.
	 * @return Url The URL with Outlook protection removed, if applicable.
	 */
	private static function stripOutlookProtection(Url $url): Url
	{
		if ($url->getHost() === 'safelinks.protection.outlook.com' || str_ends_with($url->getHost(), '.safelinks.protection.outlook.com')) {
			$originalUrl = $url->getQueryParameter('url');
			if (is_string($originalUrl) && Strings::match($originalUrl, '~^https?://~i') !== null) {
				return new Url($originalUrl);
			}
		}
		return $url;
	}

	/**
	 * Strips common tracking parameters (e.g., UTM parameters) from the URL.
	 *
	 * @param Url $url The URL to process.
	 * @return Url The URL with tracking parameters removed.
	 */
	private static function stripTrackingParameters(Url $url): Url
	{
		$query = $url->getQueryParameters();
		foreach (self::TrackingParameters as $param) {
			unset($query[$param]);
		}

		$url = clone $url;
		$url->setQuery($query);
		return $url;
	}

	private static function stripAuthentication(Url $url): Url
	{
		$url = clone $url;
		$url->user = '';
		$url->password = '';
		return $url;
	}
}
