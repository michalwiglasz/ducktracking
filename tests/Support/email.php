<?php
declare(strict_types=1);

use DuckTracking\Model\Email\EmailParser;
use Nette\Bootstrap\Configurator;

function emailParser(): EmailParser
{
	$root = dirname(__DIR__, 2);
	$config = new Configurator;
	$config->setDebugMode(true);
	$config->setTempDirectory(sys_get_temp_dir() . '/ducktracking-tests-' . md5($root));
	$config->addStaticParameters(['appDir' => $root . '/app', 'wwwDir' => $root . '/www']);
	$config->addDynamicParameters(['secretKey' => random_bytes(32)]);
	$config->addConfig($root . '/config/main.neon');
	$config->addConfig(['parameters' => ['dsn' => 'mysql:host=invalid', 'dbUser' => '', 'dbPassword' => '']]);
	return $config->createContainer()->getByType(EmailParser::class);
}

function message(string $from, string $subject, string $body): string
{
	return "From: $from\r\nDate: Thu, 31 Dec 2026 23:30:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body";
}

function pplEmail(string $subject, string $day): string
{
	return "From: support@ppl.cz\r\nDate: $day Jun 2026 10:00:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
		. "Odesílatel: Test Číslo zásilky: 0004567 PIN pro převzetí zásilky: 0042";
}
