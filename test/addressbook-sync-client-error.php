<?php

// Run with: php test/addressbook-sync-client-error.php
// When the DAV client could not be made, Sync() logged the error and went on
// to read the unset $oClient: an "Undefined variable" warning on top of it.
// (SnappyMail 7d861eb92)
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

	class NoClientBook extends \Tachyon\Providers\AddressBook\PdoAddressBook
	{
		public function __construct()
		{
			(new ReflectionProperty(\Tachyon\Providers\AddressBook\PdoAddressBook::class, 'iUserID'))->setValue($this, 1);
		}
		public function getDavClient() : ?\Tachyon\Util\DAV\Client
		{
			throw new \RuntimeException('no CardDAV URL');
		}
	}

	$warnings = [];
	set_error_handler(function (int $no, string $message) use (&$warnings) { $warnings[] = $message; return true; });
	$result = (new NoClientBook)->Sync();
	restore_error_handler();
	check(false === $result, 'Sync() did not fail');
	check([] === $warnings, 'Sync() warned: '.implode('; ', $warnings));

	echo "addressbook-sync-client-error: ok\n";
}
