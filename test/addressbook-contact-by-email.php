<?php

// Run with: php test/addressbook-contact-by-email.php
// GetContactByEmail() matched with LIKE '%address%', so a sender at
// ceo@example.co got the contact of ceo@example.com, and the avatars plugin
// showed that contact's photo next to the lookalike.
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
				public function Get(string $section, string $name, $default = null)
				{
					return ['contacts' => ['type' => 'sqlite', 'sqlite_global' => true]][$section][$name] ?? $default;
				}
			};
		}
		public static function Actions() : object
		{
			return new class {
				public function logMask(string $value) : void {}
			};
		}
		public static function Logger() { return null; }
	}
}

namespace {
	define('APP_VERSION', 'test');
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/addressbook-by-email-'.getmypid().'/');
	mkdir(APP_PRIVATE_DATA);
	register_shutdown_function(static fn() => exec('rm -rf '.escapeshellarg(APP_PRIVATE_DATA)));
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

	$book = new \Tachyon\Providers\AddressBook\PdoAddressBook();
	check($book->SetEmail('me@example.com'), 'no address book user');
	$book->IncFrec(['CEO <CEO@Example.com>']);

	check(null !== $book->GetContactByEmail('ceo@example.com'), 'the contact is not found by its address');
	check(null !== $book->GetContactByEmail('CEO@Example.com'), 'the contact is not found as written');
	check(null === $book->GetContactByEmail('ceo@example.co'), 'ceo@example.co matched the contact of ceo@example.com');
	check(null === $book->GetContactByEmail('o@example.com'), 'o@example.com matched the contact of ceo@example.com');

	echo "addressbook-contact-by-email: ok\n";
}
