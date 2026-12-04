<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Content-Type: text/plain; charset=UTF-8');

if (!in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true)) {
	http_response_code(403);
	exit('Otevřete test přes HTTPS.');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	header('Content-Type: text/html; charset=UTF-8');
	echo '<!doctype html><html lang="cs"><meta charset="utf-8"><title>Test IMAP</title><h1>Test IMAP pro Seznam Email Profi</h1>
	<form method="post"><label>Klíč testu <input type="password" name="key" required></label>
	<button>Otestovat připojení</button></form></html>';
	return;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: GET, POST');
	exit;
}

$configFile = dirname(__DIR__) . '/imap-test.local.php';
if (!is_readable($configFile)) {
	http_response_code(503);
	exit('Chybí soukromá konfigurace testu.');
}

$config = require $configFile;
if (!is_string($config['key'] ?? null) || strlen($config['key']) < 24
	|| !is_string($_POST['key'] ?? null) || !hash_equals($config['key'], $_POST['key'])
) {
	http_response_code(403);
	exit('Neplatný klíč testu.');
}

foreach (['username', 'password'] as $field) {
	if (!is_string($config[$field] ?? null) || $config[$field] === '' || str_contains($config[$field], "\0")) {
		http_response_code(503);
		exit('Zkontrolujte konfiguraci schránky.');
	}
}

function readImapLine($socket): string
{
	$line = fgets($socket, 8192);
	if ($line === false || !str_ends_with($line, "\n")) {
		throw new RuntimeException;
	}

	return $line;
}

function readResult($socket, string $tag): void
{
	for ($i = 0; $i < 100; $i++) {
		$line = readImapLine($socket);
		if (str_starts_with($line, '* ')) {
			continue;
		}

		if (!preg_match('~^' . $tag . ' OK\b~i', $line)) {
			throw new RuntimeException;
		}

		return;
	}

	throw new RuntimeException;
}

function sendLine($socket, #[SensitiveParameter] string $line): void
{
	$line .= "\r\n";
	if (fwrite($socket, $line) !== strlen($line)) {
		throw new RuntimeException;
	}
}

$stage = 'spojení TLS s imap.seznam.cz na portu 993 (DNS, síť nebo certifikát)';
$socket = null;
try {
	$context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
	$socket = @stream_socket_client('tls://imap.seznam.cz:993', timeout: 5, context: $context); // @ is escalated to exception
	if ($socket === false) {
		throw new RuntimeException;
	}

	stream_set_timeout($socket, 4);
	$stage = 'úvodní odpověď IMAP serveru';
	if (!preg_match('~^\* OK\b~i', readImapLine($socket))) {
		throw new RuntimeException;
	}
	echo "Spojení TLS a odpověď IMAP jsou v pořádku.\n";

	$stage = 'přihlášení (zkontrolujte adresu a heslo pro poštovní aplikaci)';
	sendLine($socket, 'a1 AUTHENTICATE PLAIN');
	if (!str_starts_with(readImapLine($socket), '+')) {
		throw new RuntimeException;
	}
	sendLine($socket, base64_encode("\0" . $config['username'] . "\0" . $config['password']));
	readResult($socket, 'a1');
	echo "Přihlášení proběhlo úspěšně.\n";

	$stage = 'otevření složky INBOX pro čtení';
	sendLine($socket, 'a2 EXAMINE INBOX');
	readResult($socket, 'a2');
	echo "Test prošel. INBOX lze otevřít pro čtení.\n";
} catch (Throwable) {
	echo "Test selhal ve fázi: $stage.\n";
} finally {
	if (is_resource($socket)) {
		fclose($socket);
	}
}
