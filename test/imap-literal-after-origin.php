<?php

// Run with: php test/imap-literal-after-origin.php
// Some servers (GreenMail) answer a partial fetch with BODY[1]<0>{5} and no
// space before the literal. The parser took "{5}" as part of the atom and the
// fetch failed. (SnappyMail 898d87f2d)
namespace Tachyon\Util {
	abstract class Log
	{
		public static function __callStatic(string $name, array $arguments) : void {}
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

	$parse = function (string $answer) : array {
		$imap = new \MailSo\Imap\ImapClient;
		$imap->Settings = (new ReflectionClass(\MailSo\Imap\Settings::class))->newInstanceWithoutConstructor();
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, $answer);
		rewind($stream);
		(new ReflectionProperty(\MailSo\Net\NetClient::class, 'rConnect'))->setValue($imap, $stream);
		$response = (new ReflectionMethod($imap, 'partialParseResponse'))->invoke($imap);
		return $response->ResponseList;
	};

	$fetch = fn(array $list) => $list[3] ?? [];
	foreach (["* 1 FETCH (UID 7 BODY[1]<0> {5}\r\nHello)\r\n", "* 1 FETCH (UID 7 BODY[1]<0>{5}\r\nHello)\r\n"] as $answer) {
		$items = $fetch($parse($answer));
		$label = json_encode(substr($answer, 0, 32));
		check(['UID', '7', 'BODY[1]<0>', 'Hello'] === $items, "{$label} parses as ".json_encode($items));
	}

	echo "imap-literal-after-origin: ok\n";
}
