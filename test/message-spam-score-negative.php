<?php

// Run with: php test/message-spam-score-negative.php
// X-Spam-Status: No, -2.1/5.0 (and the X-Spam-Info fallback) was read as a
// score of 2.1: a clean message showed a spam score of 42%.
// (SnappyMail 30a869a76)
namespace Tachyon\Util {
	abstract class Log
	{
		public static function __callStatic(string $name, array $arguments) : void {}
	}
}

namespace Tachyon {
	abstract class Api
	{
		public static function Config() : object
		{
			return new class {
				public function Get(string $section, string $name, $default = null) { return $default; }
			};
		}
	}
}

namespace {
	define('APP_VERSION', 'test');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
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

	class HeadersOnly extends \MailSo\Imap\FetchResponse
	{
		public function __construct(private string $headers) {}
		public function GetFetchBodyStructure() : ?\MailSo\Imap\BodyStructure { return null; }
		public function GetFetchValue(string $sFetchItemName) { return 'INTERNALDATE' === $sFetchItemName ? '' : null; }
		public function GetHeaderFieldsValue() : string { return $this->headers; }
	}

	$message = fn(string $headers) => \MailSo\Mail\Message::fromFetchResponse('INBOX', new HeadersOnly("Subject: x\r\n{$headers}\r\n\r\n"));

	$ham = $message('X-Spam-Status: No, -2.1/5.0');
	check(0 === $ham->SpamScore, "a negative score shows as {$ham->SpamScore}%");
	check('-2.1 / 5.0' === $ham->sSpamResult, "the result reads '{$ham->sSpamResult}'");

	$info = $message("X-Spam-Status: No\r\nX-Spam-Info: -1.5/5.0 points");
	check(0 === $info->SpamScore, "a negative X-Spam-Info score shows as {$info->SpamScore}%");

	$spam = $message('X-Spam-Status: Yes, 7.5/5.0');
	check(100 === $spam->SpamScore && $spam->bIsSpam, 'a spam score is no longer read');
	$some = $message('X-Spam-Status: No, 2.5/5.0');
	check(50 === $some->SpamScore, "2.5/5.0 shows as {$some->SpamScore}%");

	echo "message-spam-score-negative: ok\n";
}
