<?php

// Run with: php test/header-empty-name.php
// A header line starting with ":" has an empty name. NewInstanceFromEncodedString()
// returned false for it despite its Header return type, so parsing the headers
// of such a message threw a TypeError, and with imap.message_all_headers on, one
// such message broke the message list of its folder.
define('APP_VERSION', 'test');
spl_autoload_register(static function (string $class): void {
	$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/'.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

$oHeaders = new \MailSo\Mime\HeaderCollection("From: a@example.com\r\n:x\r\nSubject: s\r\n");
if ('s' !== $oHeaders->ValueByName('Subject') || 'a@example.com' !== $oHeaders->ValueByName('From')) {
	throw new RuntimeException('the headers around the empty name were lost');
}

echo "header-empty-name: ok\n";
