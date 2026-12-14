<?php

// Run with: php test/change-password-ldap-salt.php
// change-password's LDAP driver made its salt with an invalid pattern
// ('#+/=#'), so preg_replace() returned null and the salt was always empty:
// {CRYPT} stored crypt($password, '') = "*0", which no password matches, and
// {SSHA} hashed without salt. (SnappyMail 639c265aa)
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
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/change-password-ldap-salt-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/change-password/drivers/ldap.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	$config = new \Tachyon\Config\Plugin('change-password', ChangePasswordDriverLDAP::configMapping());
	$driver = new ChangePasswordDriverLDAP($config, new \MailSo\Log\Logger(false));
	$salt = fn(int $length) => @(new ReflectionMethod($driver, 'getSalt'))->invoke($driver, $length);

	for ($i = 0; $i < 200; ++$i) {
		$two = $salt(2);
		check(1 === preg_match('#^[./0-9A-Za-z]{2}$#', $two), 'a {CRYPT} salt is not two salt characters: '.var_export($two, true));
		$hash = crypt('secret', $two);
		check('*0' !== $hash && hash_equals($hash, crypt('secret', $hash)), '{CRYPT} stores a hash no password matches');
		check(4 === strlen($salt(4)), 'an {SSHA} salt is not four bytes');
	}
	check($salt(4) !== $salt(4) || $salt(4) !== $salt(4), 'the salt does not change');

	echo "change-password-ldap-salt: ok\n";
}
