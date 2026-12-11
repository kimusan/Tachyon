<?php

// Run with: php test/identity-account-name.php
// An additional account added with a name sent mail with the bare address:
// its primary identity, nameless until edited, did not fall back to the
// account's name. (SnappyMail 9335626c0)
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

	$account = function (string $name) {
		$account = (new ReflectionClass(\Tachyon\Model\AdditionalAccount::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, 'work@example.com');
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'sName'))->setValue($account, $name);
		return $account;
	};
	$primary = fn($account) => (new \Tachyon\Providers\Identities([]))->GetIdentities($account, false)[0];

	$identity = $primary($account('Bob at Work'));
	check('work@example.com' === $identity->Email(), 'the primary identity has another address');
	check('Bob at Work' === $identity->Name(), "the account's name is not used for its nameless identity: '{$identity->Name()}'");
	check('' === $primary($account(''))->Name(), 'an account without a name got one');

	echo "identity-account-name: ok\n";
}
