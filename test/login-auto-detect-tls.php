<?php

// Run with: php test/login-auto-detect-tls.php
// With the security type "detect" (9), IMAP, SMTP and Sieve use STARTTLS only
// when the server's greeting offers it. The greeting is not protected, so
// someone on the way can remove the offer, and the login then went out in
// clear. login-autoconfig sets this type when the discovered settings name no
// encryption. Now no login is attempted without TLS unless the server is on
// this machine.
$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

use MailSo\Net\Enumerations\ConnectionSecurityType as Type;

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

// Login() on a client that is not connected: no TLS, as after a stripped
// STARTTLS offer. Refused means this exception, before anything else
function refusedInClear(string $client, string $settings, string $host, int $type): bool
{
	$o = new $client;
	$s = (new ReflectionClass($settings))->newInstanceWithoutConstructor();
	$s->host = $host;
	$s->port = 143;
	$s->type = $type;
	$s->username = 'user@example.com';
	$s->passphrase = new \Tachyon\Util\SensitiveString('secret');
	$s->SASLMechanisms = ['PLAIN', 'LOGIN'];
	(new ReflectionProperty(\MailSo\Net\NetClient::class, 'Settings'))->setValue($o, $s);
	try {
		$o->Login($s);
	} catch (\MailSo\Net\Exceptions\SocketUnsuppoterdSecureConnectionException $e) {
		return true;
	} catch (\Throwable $e) {
		// Failed some other way: not connected
	}
	return false;
}

foreach ([
	'IMAP' => [\MailSo\Imap\ImapClient::class, \MailSo\Imap\Settings::class],
	'SMTP' => [\MailSo\Smtp\SmtpClient::class, \MailSo\Smtp\Settings::class],
	'Sieve' => [\MailSo\Sieve\SieveClient::class, \MailSo\Sieve\Settings::class],
] as $name => [$client, $settings]) {
	// "detect" to another machine: refused
	foreach (['mail.example.com', '127.evil.example'] as $host) {
		check(refusedInClear($client, $settings, $host, Type::AUTO_DETECT), "{$name}: {$host} with detect not refused");
	}
	// on this machine: allowed, as before
	foreach (['localhost', '127.0.0.1', '[::1]', 'unix:///run/dovecot/imap'] as $host) {
		check(!refusedInClear($client, $settings, $host, Type::AUTO_DETECT), "{$name}: {$host} with detect refused");
	}
	// an explicit choice is left alone: "none" is what the admin asked for
	check(!refusedInClear($client, $settings, 'mail.example.com', Type::NONE), "{$name}: explicit none refused");
}

echo "ok\n";
