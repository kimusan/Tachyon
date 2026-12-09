<?php

// Run with: php test/change-password-current.php
// A wrong current password costs login.fault_delay, as a failed login does.

// SensitiveString registers its value with the logger's mask through
// Tachyon\Api, which needs the whole application: a stand-in.
namespace Tachyon {
	abstract class Api
	{
		public static function Actions() : object
		{
			return new class {
				public function logMask(string $s) : void {}
			};
		}
	}
}

namespace {
	define('APP_VERSION', 'test');
	// Plugin configs are only held in memory here, nothing is written
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/change-password-current-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/change-password/index.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	class TestActions extends \Tachyon\Actions
	{
		public function __construct(public \Tachyon\Model\Account $account) {}
		public function GetAccount(bool $bThrowExceptionOnFalse = false) : ?\Tachyon\Model\Account { return $this->account; }
		public function StaticI18N(string $sKey) : string { return $sKey; }
	}
	class TestManager extends \Tachyon\Plugins\Manager
	{
		public function __construct(private \Tachyon\Actions $actions) {}
		public function Actions() : \Tachyon\Actions { return $this->actions; }
	}
	class TestChangePassword extends ChangePasswordPlugin
	{
		public int $delays = 0;
		protected function wrongPasswordDelay() : void { ++$this->delays; }
	}

	$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, 'user@example.com');
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'oImapPass'))->setValue($account, new \Tachyon\Util\SensitiveString('current secret'));
	$actions = new TestActions($account);

	$plugin = new TestChangePassword();
	(new ReflectionProperty(\Tachyon\Plugins\AbstractPlugin::class, 'oPluginManager'))->setValue($plugin, new TestManager($actions));
	$plugin->SetPluginConfig(new \Tachyon\Config\Plugin('change-password', $plugin->configMapping()));

	$change = function (array $params) use ($plugin, $actions) {
		(new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams'))->setValue($actions, $params);
		try {
			$plugin->ChangePassword();
			return 0;
		} catch (\Tachyon\Exceptions\ClientException $e) {
			return $e->getCode();
		}
	};

	check(ChangePasswordPlugin::CurrentPasswordIncorrect === $change(['PrevPassword' => 'guess', 'NewPassword' => 'x']),
		'a wrong current password is not refused');
	check(1 === $plugin->delays, 'a wrong current password is answered at once');
	check(ChangePasswordPlugin::NewPasswordShort === $change(['PrevPassword' => 'current secret', 'NewPassword' => 'x']),
		'the right current password is refused');
	check(1 === $plugin->delays, 'the right current password waits');

	echo "change-password-current: ok\n";
}
