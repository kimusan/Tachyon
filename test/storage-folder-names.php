<?php

// Run with: php test/storage-folder-names.php
// Account folders were named with SecureFileName(), which turns + & : | and
// more into "-", so alice+tag@ and alice-tag@ shared one folder of settings,
// identities and keys (GHSA-m3v9-gh63-3jc8). EncodeFileName() gives every
// name its own folder. An old folder moves to its new name only when the
// .cryptkey in it opens with the login's secret: it may be the other login's.

namespace Tachyon\Util {
	abstract class Log
	{
		public static array $lines = [];
		public static function __callStatic(string $name, array $arguments) : void { static::$lines[] = $arguments[1] ?? ''; }
	}
}

namespace Tachyon {
	abstract class Api
	{
		public static array $config = [];
		public static ?object $storage = null;
		public static ?object $main = null;
		public static function Config() : object
		{
			return new class {
				public function Get(string $section, string $name, $default = null) {
					return Api::$config["{$section}.{$name}"] ?? $default;
				}
			};
		}
		public static function Actions() : object
		{
			return new class {
				public function StorageProvider() : object { return Api::$storage; }
				public function getMainAccountFromToken() : object { return Api::$main; }
				public function logMask(string $s) : void {}
			};
		}
	}
}

namespace {
	define('APP_SALT', 'test-salt');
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

	use MailSo\Base\Utils;
	use Tachyon\Model\MainAccount;
	use Tachyon\Providers\Storage\Enumerations\StorageType;

	// One name, one folder
	$aNames = ['alice-tag', 'alice+tag', 'alice&tag', 'alice:tag', 'alice#2b-tag', 'alice#2btag', 'alice#2b',
		'alice', 'alice-', 'alice+', 'a|b', 'a/b', 'a\\b', "a\x01b", 'ab', "a\u{200B}b", "a\xFFb", "a\xFE\xFFb",
		'.', '..', '...', '#2e', '#2e#2e', '.unknown', 'ålice', 'ålice+x'];
	$aSeen = [];
	foreach ($aNames as $sName) {
		$sEncoded = Utils::EncodeFileName($sName);
		check(!isset($aSeen[$sEncoded]), "'{$sName}' and '" . ($aSeen[$sEncoded] ?? '') . "' share the folder '{$sEncoded}'");
		$aSeen[$sEncoded] = $sName;
		check(!preg_match('#[/\\\\]#', $sEncoded) && !preg_match('/^\.+$/D', $sEncoded), "'{$sEncoded}' can leave its folder");
	}
	check(Utils::SecureFileName('alice+tag') === Utils::SecureFileName('alice-tag'), 'the old names no longer collide: test is stale');
	// Ordinary names keep the folder they had
	foreach (['alice', 'alice-tag', 'first.last', 'ålice', 'x_y=z'] as $sName) {
		check(Utils::EncodeFileName($sName) === Utils::SecureFileName($sName), "'{$sName}' got a new folder name");
	}

	$sData = sys_get_temp_dir().'/storage-folder-names-'.getmypid();
	register_shutdown_function(fn() => Utils::RecRmDir($sData));
	$oDriver = new \Tachyon\Providers\Storage\FileStorage($sData);
	\Tachyon\Api::$storage = new \Tachyon\Providers\Storage($oDriver);

	function account(string $sEmail, string $sPass) : MainAccount
	{
		$o = (new ReflectionClass(MainAccount::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($o, $sEmail);
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'oImapPass'))->setValue($o, new \Tachyon\Util\SensitiveString($sPass));
		return $o;
	}
	// An old folder with settings and a .cryptkey sealed with $sPass
	function legacy(string $sData, string $sLocal, ?string $sPass, string $sSettings) : string
	{
		$sDir = "{$sData}/example.com/".Utils::SecureFileName($sLocal);
		mkdir("{$sDir}/.pgp", 0700, true);
		file_put_contents("{$sDir}/settings", $sSettings);
		file_put_contents("{$sDir}/.pgp/key", 'pgp');
		null === $sPass || file_put_contents("{$sDir}/.cryptkey", MainAccount::sealCryptKey(bin2hex(random_bytes(32)), $sPass));
		return $sDir;
	}
	$fSettings = fn(string $sEmail) => (string) \Tachyon\Api::$storage->Get(account($sEmail, ''), StorageType::CONFIG, 'settings', '');

	// The old folder alice-tag is alice+tag's: its .cryptkey opens with that
	// password, so it moves, .pgp and all
	$sOld = legacy($sData, 'alice+tag', 'plus-pass', 'plus settings');
	account('alice+tag@example.com', 'plus-pass')->migrateLegacyStorage();
	check(!is_dir($sOld), 'the proven folder was not moved');
	check('plus settings' === $fSettings('alice+tag@example.com'), 'settings did not move with the folder');
	check('pgp' === file_get_contents("{$sData}/example.com/".Utils::EncodeFileName('alice+tag').'/.pgp/key'), '.pgp did not move');
	check('' === $fSettings('alice-tag@example.com'), 'alice-tag still sees what alice+tag had');

	// The old folder is alice-tag's own (alice-tag keeps it, its name is
	// unchanged): alice+tag cannot open its .cryptkey, so it stays put
	Utils::RecRmDir($sData);
	$sOld = legacy($sData, 'alice-tag', 'minus-pass', 'minus settings');
	account('alice+tag@example.com', 'plus-pass')->migrateLegacyStorage();
	check(is_dir($sOld), 'another login\'s folder was moved');
	check('minus settings' === $fSettings('alice-tag@example.com'), 'alice-tag lost its settings');
	check('' === $fSettings('alice+tag@example.com'), 'alice+tag reads alice-tag\'s settings');

	// security.insecure_cryptkey seals with the address, and the addresses
	// differ, so that is proof too
	Utils::RecRmDir($sData);
	\Tachyon\Api::$config['security.insecure_cryptkey'] = true;
	legacy($sData, 'alice-tag', 'alice-tag@example.com', 'minus settings');
	account('alice+tag@example.com', 'x')->migrateLegacyStorage();
	check('' === $fSettings('alice+tag@example.com'), 'insecure_cryptkey: alice+tag took alice-tag\'s folder');
	Utils::RecRmDir($sData);
	legacy($sData, 'alice+tag', 'alice+tag@example.com', 'plus settings');
	account('alice+tag@example.com', 'x')->migrateLegacyStorage();
	check('plus settings' === $fSettings('alice+tag@example.com'), 'insecure_cryptkey: the own folder did not move');
	unset(\Tachyon\Api::$config['security.insecure_cryptkey']);

	// No .cryptkey, no proof: left where it is, and said so
	Utils::RecRmDir($sData);
	\Tachyon\Util\Log::$lines = [];
	$sOld = legacy($sData, 'alice+tag', null, 'plus settings');
	account('alice+tag@example.com', 'plus-pass')->migrateLegacyStorage();
	check(is_dir($sOld) && '' === $fSettings('alice+tag@example.com'), 'a folder without .cryptkey was moved');
	check((bool) preg_grep('/not moved/', \Tachyon\Util\Log::$lines), 'the folder left behind was not logged');

	// Once the new folder exists, nothing more is moved into it
	Utils::RecRmDir($sData);
	mkdir("{$sData}/example.com/".Utils::EncodeFileName('alice+tag'), 0700, true);
	$sOld = legacy($sData, 'alice+tag', 'plus-pass', 'plus settings');
	account('alice+tag@example.com', 'plus-pass')->migrateLegacyStorage();
	check(is_dir($sOld), 'an old folder was moved over an existing new one');

	// An additional account's folder inside the main one is the same user's:
	// copied to its new name, and the old one stays for a sibling that mapped
	// to it as well
	Utils::RecRmDir($sData);
	$oLocal = new \Tachyon\Providers\Storage\FileStorage($sData, true);
	$oMain = account('main@example.com', 'p');
	$oAdditional = (new ReflectionClass(\Tachyon\Model\AdditionalAccount::class))->newInstanceWithoutConstructor();
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($oAdditional, 'bob+work@example.org');
	\Tachyon\Api::$main = $oMain;
	$sOldSub = "{$sData}/example.com/main/".Utils::SecureFileName('bob+work@example.org');
	mkdir($sOldSub, 0700, true);
	file_put_contents("{$sOldSub}/settings_local", 'work settings');
	$sPath = $oLocal->GenerateFilePath($oAdditional, StorageType::CONFIG);
	check(str_ends_with($sPath, '/'.Utils::EncodeFileName('bob+work@example.org').'/'), 'additional account folder not named the new way');
	check('work settings' === @file_get_contents("{$sPath}settings_local"), 'additional account settings were not copied');
	check(is_file("{$sOldSub}/settings_local"), 'the old additional account folder was not left in place');

	echo "OK\n";
}
