<?php

// Run with: php test/sasl-scram-iterations.php
// The SCRAM iteration count comes from the mail server and went straight
// into hash_pbkdf2(). A hostile server (one that login-autoconfig or
// auto-domain-grab lets anyone name) could ask for PHP_INT_MAX and keep the
// worker busy until the time limit. Counts above a million are refused now.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

// The client's answer to a server's first message with iteration count $i,
// or null if refused
function exchange(string $i): ?string
{
	$scram = \Tachyon\Util\SASL::factory('SCRAM-SHA-256');
	$scram->base64 = false;
	$first = $scram->authenticate('user', 'secret');
	parse_str(strtr(substr($first, strlen('n,,')), ',', '&'), $v);
	$serverFirst = "r={$v['r']}server,s=" . base64_encode('salt-for-test') . ",i={$i}";
	$started = microtime(true);
	try {
		$final = $scram->challenge($serverFirst);
	} catch (\Exception $e) {
		$final = null;
	}
	check(microtime(true) - $started < 5, "i={$i} took " . round(microtime(true) - $started, 1) . ' s');
	return $final;
}

// What servers use
foreach (['4096', '1000000'] as $i) {
	check(null !== exchange($i), "i={$i} refused");
}
// A server asking for the impossible, or for something that is not a count
foreach ([(string) PHP_INT_MAX, '1000001', '4096x'] as $i) {
	check(null === exchange($i), "i={$i} not refused");
}

echo "ok\n";
