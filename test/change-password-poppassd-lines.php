<?php

// Run with: php test/change-password-poppassd-lines.php
// poppassd is one command per line, so a line break in a password must not
// reach it: the driver refuses before it connects.
// SensitiveString registers its value with the logger's mask, and the
// connection settings read the TLS defaults, both through Tachyon\Api, which
// needs the whole application: a stand-in.
namespace Tachyon {
	abstract class Api
	{
		public static function Actions() : object
		{
			return new class {
				public function logMask(string $s) : void {}
			};
		}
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
	// Plugin configs are only held in memory here, nothing is written
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/change-password-poppassd-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/change-password-poppassd/driver.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	class RecordingDriver extends ChangePasswordPoppassdDriver
	{
		public int $connects = 0;
		public function Connect(\MailSo\Net\ConnectSettings $oSettings) : void
		{
			++$this->connects;
			throw new \RuntimeException('no server here');
		}
	}

	$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, 'user@example.com');
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'sImapUser'))->setValue($account, 'user@example.com');

	$change = function (string $old, string $new) use ($account) {
		$config = new \Tachyon\Config\Plugin('change-password-poppassd', ChangePasswordPoppassdDriver::configMapping());
		$config->Set('plugin', 'poppassd_allowed_emails', '*');
		$driver = new RecordingDriver($config, new \MailSo\Log\Logger(false));
		$result = $driver->ChangePassword($account, new \Tachyon\Util\SensitiveString($old), new \Tachyon\Util\SensitiveString($new));
		return [$result, $driver->connects];
	};

	[$result, $connects] = $change('old', 'new');
	check(1 === $connects, 'a plain password change does not reach the server');
	foreach (["new\r\nuser root", "new\nquit", "new\0x"] as $new) {
		[$result, $connects] = $change('old', $new);
		check(false === $result && 0 === $connects, 'a new password with a line break or NUL is sent: '.json_encode($new));
	}
	[$result, $connects] = $change("old\r\nuser root", 'new');
	check(false === $result && 0 === $connects, 'an old password with a line break is sent');

	echo "change-password-poppassd-lines: ok\n";
}
