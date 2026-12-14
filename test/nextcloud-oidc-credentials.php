<?php

// Run with: php test/nextcloud-oidc-credentials.php
// With Nextcloud's oidc_login app, the Tachyon app logged in with the password
// "oidc_login|<uid>" as a plain string, but LoginProcess() takes a
// SensitiveString: the TypeError was caught as a failed login, so OIDC
// auto-login never worked. (SnappyMail 2c54ac9be)

namespace OCP {
	class Server
	{
		public static function get(string $c)
		{
			return match ($c) {
				IUserSession::class => new class {
					function getUser() { return new class { function getUID() { return 'alice'; } }; }
				},
				IConfig::class => new class {
					function getUserValue($uid, $app, $key, $default = '') { return 'email' === $key ? 'alice@example.com' : $default; }
					function getAppValue($app, $key, $default = '') { return 'tachyon-autologin-oidc' === $key ? true : $default; }
				},
				ISession::class => new class extends \ArrayObject {
					function __construct() { parent::__construct(['tachyon-nc-uid' => 'alice', 'is_oidc' => true, 'oidc_access_token' => 'token']); }
					function get($k) { return $this[$k] ?? null; }
				},
				App\IAppManager::class => new class { function isEnabledForUser($app) { return 'oidc_login' === $app; } },
				default => throw new \LogicException($c),
			};
		}
	}
	interface IUserSession {}
	interface IConfig {}
	interface IURLGenerator {}
	interface ISession {}
	interface IGroupManager {}
}
namespace OCP\App { interface IAppManager {} }
namespace OCP\AppFramework\Http { class Response {} }

namespace Tachyon\Util {
	class Log
	{
		public static function __callStatic($m, $a) {}
	}
}

namespace {
	define('APP_VERSION', 'test');
	spl_autoload_register(static function (string $class): void {
		$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php';
		if (str_starts_with($class, 'Tachyon\\Util\\') && is_file($file)) {
			require_once $file;
		}
	});
	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}
}

// SensitiveString masks its value in Tachyon's log
namespace Tachyon {
	abstract class Api
	{
		public static function Actions() : object { return new class { function logMask($v) {} }; }
	}
}

namespace {
	require dirname(__DIR__).'/integrations/nextcloud/tachyon/lib/Util/TachyonHelper.php';

	$credentials = (new ReflectionMethod(\OCA\Tachyon\Util\TachyonHelper::class, 'getLoginCredentials'))->invoke(null);
	check('alice@example.com' === $credentials[1], 'the OIDC login has no address');
	check($credentials[2] instanceof \Tachyon\Util\SensitiveString, 'the OIDC password is not a SensitiveString, so LoginProcess() refuses it');
	check('oidc_login|alice' === (string) $credentials[2], 'the OIDC password is not oidc_login|<uid>');

	echo "nextcloud-oidc-credentials: ok\n";
}
