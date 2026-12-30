<?php

// Run with: php test/idn-display.php
// Sender domains were converted from punycode for display with no check, so
// xn--pypal-4ve.com was shown as pаypal.com (Cyrillic а), and phishing-guard's
// check for "xn--" in the sender's domain could never fire.
define('APP_VERSION', 'test');
spl_autoload_register(static function (string $class): void {
	if (str_starts_with($class, 'Tachyon\\Util\\')) {
		$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php';
	} else {
		$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/'.str_replace('\\', '/', $class).'.php';
	}
	if (is_file($file)) {
		require_once $file;
	}
});

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function shown(string $sAddress): string
{
	return \MailSo\Mime\Email::Parse($sAddress)->jsonSerialize()['email'];
}

if (!class_exists('Spoofchecker')) {
	echo "idn-display: skipped (no intl)\n";
	exit;
}

check('service@xn--pypal-4ve.com' === shown('service@xn--pypal-4ve.com'), 'a mixed-script domain was shown as '.shown('service@xn--pypal-4ve.com'));
check('anna@müller.de' === shown('anna@xn--mller-kva.de'), 'müller.de was not shown in Unicode');
check('info@example.com' === shown('info@example.com'), 'an ASCII domain changed');

echo "idn-display: ok\n";
