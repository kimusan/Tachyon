<?php

// Run with: php test/logout-forgets-account.php
// Logout() cleared the cookies but the request kept the account it had read
// from them, so anything after a logout in the same request still saw the old
// user. The Nextcloud app logs out another user's session and then logs in
// within one request, and got the old user back.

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

$actions = (new ReflectionClass(\Tachyon\Actions::class))->newInstanceWithoutConstructor();
$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
$main = new ReflectionProperty(\Tachyon\Actions::class, 'oMainAuthAccount');
$main->setValue($actions, $account);
check($account === $actions->getMainAccountFromToken(false), 'setup: no account');

$actions->Logout(true);
check(null === $actions->getMainAccountFromToken(false), 'the request still has the account after Logout()');
check(null === $actions->getAccountFromToken(false), 'the request still has an account after Logout()');

// Logging out an additional account leaves the main one alone
$main->setValue($actions, $account);
$actions->Logout(false);
check($account === $actions->getMainAccountFromToken(false), 'Logout(false) dropped the main account');

echo "ok\n";
}
