<?php

// Run with: php test/cookies-garbled.php
// A login cookie that was not JSON once decoded (cut off, edited, from another
// app) made Crypt::DecryptFromJSON() throw, on every request, and nothing
// cleared it: the additional-account cookie broke every request until the
// next login. Now it reads as no cookie and is cleared. (Rest of SnappyMail
// a76332278; the other cases already read as null and get cleared.)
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
	define('APP_SALT', 'test-salt-'.bin2hex(random_bytes(8)));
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

	use Tachyon\Util\Cookies;

	foreach (['not json at all', '{"cut off', '"just a string"'] as $garbage) {
		$_COOKIE = ['smadditional' => \MailSo\Base\Utils::UrlSafeBase64Encode($garbage)];
		try {
			$value = Cookies::getSecure('smadditional');
		} catch (\Throwable $e) {
			throw new RuntimeException(json_encode($garbage).' throws '.get_class($e));
		}
		check(null === $value, json_encode($garbage).' reads as '.json_encode($value));
		check(!Cookies::has('smadditional') || '"just a string"' === $garbage, json_encode($garbage).' is not cleared');
	}

	echo "cookies-garbled: ok\n";
}
