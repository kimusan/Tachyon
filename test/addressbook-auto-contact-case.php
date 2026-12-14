<?php

// Run with: php test/addressbook-auto-contact-case.php
// IncFrec() lowercased the stored addresses but compared the new one as it
// was written, so every message to John.Doe@example.com collected another
// contact for it. (SnappyMail 6ef8a9a39)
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
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/addressbook-case-'.getmypid().'/');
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
	$count = function () use ($book) : int {
		$total = 0;
		$book->GetContacts(0, 100, '', $total);
		return $total;
	};

	$book->IncFrec(['John Doe <John.Doe@example.com>']);
	check(1 === $count(), 'the first message collects no contact');
	$book->IncFrec(['John Doe <John.Doe@example.com>']);
	$book->IncFrec(['john.doe@example.com']);
	check(1 === $count(), 'messages to the same address collected '.$count().' contacts');

	echo "addressbook-auto-contact-case: ok\n";
}
