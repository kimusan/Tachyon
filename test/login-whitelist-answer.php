<?php

// Run with: php test/login-whitelist-answer.php
// An address outside a domain's whitelist was refused with its own code
// (AccountNotAllowed, "<email> not whitelisted") before any password check, while
// a listed address went on to the mail server and failed with AuthError. Any
// password told anyone which addresses the whitelist holds. It is now answered
// like a wrong password.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Tachyon's exception handler ends with status 0, so fail explicitly
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "login-whitelist-answer: {$message}\n");
		exit(1);
	}
}

$oActions = \Tachyon\Api::Actions();
\Tachyon\Api::Config()->Set('login', 'fault_delay', 0);
$oProvider = $oActions->DomainProvider();
$sDomain = 'whitelist-test.example';
$oProvider->Save(\Tachyon\Model\Domain::fromArray($sDomain, [
	'IMAP' => ['host' => '127.0.0.1', 'port' => 1, 'type' => 0],
	'SMTP' => ['host' => '127.0.0.1', 'port' => 1, 'type' => 0],
	'Sieve' => ['host' => '127.0.0.1', 'port' => 1, 'type' => 0],
	'whiteList' => 'alice'
]));
register_shutdown_function(fn() => $oProvider->Delete($sDomain));

try {
	$oActions->LoginProcess("mallory@{$sDomain}", new \Tachyon\Util\SensitiveString('guess'));
	check(false, 'an address outside the whitelist logged in');
} catch (\Tachyon\Exceptions\ClientException $e) {
	check(\Tachyon\Notifications::AuthError === $e->getCode(),
		'an address outside the whitelist got code '.$e->getCode().' instead of AuthError');
	check('' === $e->getAdditionalMessage(), 'the refusal says why: '.$e->getAdditionalMessage());
}

echo "login-whitelist-answer: ok\n";
