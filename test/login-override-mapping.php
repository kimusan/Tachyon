<?php

// Run with: php test/login-override-mapping.php
// The email mapping is stored encrypted and has to be read that way.

// Crypt reads its cipher from Tachyon\Api and logs through Tachyon\Util\Log,
// both of which need the whole application: stand-ins with the defaults.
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
	define('APP_SALT', 'salt-of-this-install');
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/login-override-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/login-override/index.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	$plugin = new LoginOverridePlugin();
	$config = new \Tachyon\Config\Plugin('login-override', (fn() => $this->configMapping())->call($plugin));
	// What the admin panel does with a SetEncrypted() property
	$config->setEncrypted('plugin', 'email_mapping', "alias@example.com:real@example.com\nother@example.com:x@example.com");
	$plugin->SetPluginConfig($config);

	$map = function (string $email) use ($plugin) {
		$imap = $pass = $smtp = '';
		$plugin->MapEmailAddress($email, $imap, $pass, $smtp);
		return $email;
	};
	check('real@example.com' === $map('alias@example.com'), 'a stored email mapping is not applied');
	check('x@example.com' === $map('other@example.com'), 'the second mapping line is not applied');
	check('nobody@example.com' === $map('nobody@example.com'), 'an unlisted address is changed');

	echo "login-override-mapping: ok\n";
}
