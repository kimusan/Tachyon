<?php

// Run with: php test/mail-func-sender.php
// With PHP mail() and labs.mail_func_additional_parameters, the From address
// went to sendmail as '-f'.$sFrom. PHP only runs escapeshellcmd() over that
// argument, which leaves paired quotes alone, so a From with quotes and
// spaces added options of its own to the sendmail command line.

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

$param = fn(string $from) => \Tachyon\Utils::SendmailFromParam($from);

check("-f'first.last+tag@sub.example.co.uk'" === $param('first.last+tag@sub.example.co.uk'), 'plain address');

// What could add options or reach the shell is left out
foreach (['"a -X/tmp/log b"@example.com', '-oQ/tmp@example.com', 'a@b@example.com', '$(id)@example.com', ''] as $from) {
	check('' === $param($from), 'not left out: ' . json_encode($from));
}

// After escapeshellcmd(), as mail() applies it, the shell sees the address as
// one argument
foreach (['first.last+tag@sub.example.co.uk'] as $from) {
	$args = [];
	exec("printf '%s\\n' " . escapeshellcmd($param($from)), $args);
	check(['-f' . $from] === $args, 'shell sees ' . json_encode($args));
}

echo "ok\n";
