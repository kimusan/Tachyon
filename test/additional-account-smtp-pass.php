<?php

// Run with: php test/additional-account-smtp-pass.php
// AdditionalAccount::NewInstanceFromTokenArray() tested $aData['smtp']['pass'],
// an undefined variable, so an additional account's own SMTP password was
// never decrypted (SMTP got the ciphertext) and never cleared when the HMAC
// did not match.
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
		public static function Actions() : object
		{
			return new class {
				public function logMask(string $value) : void {}
			};
		}
	}
}

namespace {
	define('APP_VERSION', 'test');
	define('APP_SALT', 'salt-of-this-install');
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/additional-account-'.getmypid().'/');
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

	const KEY = 'the-main-accounts-cryptkey';

	class TestMain extends \Tachyon\Model\MainAccount
	{
		public function CryptKey() : string { return KEY; }
	}
	class TestDomains extends \Tachyon\Providers\Domain
	{
		public function __construct() {}
		public function getByEmailAddress(string $sEmail) : \Tachyon\Model\Domain
		{
			return new \Tachyon\Model\Domain('example.com');
		}
	}
	class TestPlugins extends \Tachyon\Plugins\Manager
	{
		public function __construct() {}
		public function RunHook(string $sHookName, array $aArg = array(), bool $bLogHook = true) : self { return $this; }
	}
	class TestActions extends \Tachyon\Actions
	{
		public function __construct() {}
		public function getMainAccountFromToken(bool $bThrowExceptionOnFalse = true) : ?\Tachyon\Model\MainAccount
		{
			return (new ReflectionClass(TestMain::class))->newInstanceWithoutConstructor();
		}
		public function DomainProvider() : \Tachyon\Providers\Domain { return new TestDomains(); }
		public function Plugins() : \Tachyon\Plugins\Manager { return new TestPlugins(); }
	}

	$smtpPass = fn(\Tachyon\Model\Account $account) => Closure::bind(
		fn() => $this->oSmtpPass ? $this->oSmtpPass->getValue() : null, $account, \Tachyon\Model\Account::class)();
	$main = (new ReflectionClass(TestMain::class))->newInstanceWithoutConstructor();

	// An additional account with its own SMTP password, stored the way
	// Accounts.php stores it and read back the way the next request does
	$account = new \Tachyon\Model\AdditionalAccount;
	$account->setCredentials(new \Tachyon\Model\Domain('example.com'), 'other@example.com', 'other@example.com',
		new \Tachyon\Util\SensitiveString('imap-secret'), 'smtp-user', new \Tachyon\Util\SensitiveString('smtp-secret'));
	$hash = $account->asTokenArray($main);
	check(!str_contains(json_encode($hash), 'imap-secret'), 'the IMAP password is stored in plain text');
	check(!str_contains(json_encode($hash), 'smtp-secret'), 'the SMTP password is stored in plain text');

	$account = \Tachyon\Model\AdditionalAccount::NewInstanceFromTokenArray(new TestActions(), $hash, true);
	check('imap-secret' === $account->ImapPass(), 'the IMAP password is not decrypted');
	check('smtp-secret' === $smtpPass($account), 'the SMTP password is not decrypted');

	$hash['hmac'] = hash_hmac('sha1', $hash['pass'], 'another key');
	$account = \Tachyon\Model\AdditionalAccount::NewInstanceFromTokenArray(new TestActions(), $hash);
	check(null === $account || '' === (string) $smtpPass($account), 'the SMTP password is kept when the HMAC does not match');

	echo "additional-account-smtp-pass: ok\n";
}
