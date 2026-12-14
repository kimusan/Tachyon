<?php

// Run with: php test/contacts-cryptkey-locked.php
// While the CryptKey is locked (sealed with an old password), reading the
// CardDAV sync settings fails with CryptKeyError. AddressBookProvider() caught
// it and dropped the whole address book, so the contacts list came back empty
// without an error. The address book needs no key: it stays, only sync is off,
// and a sync asks for the key (error 111) instead. AppData shows the sync
// settings without the password, so it must not need the key either: it threw
// CryptKeyError, and the app did not load.
namespace Tachyon\Util {
	abstract class Log
	{
		public static function __callStatic(string $name, array $arguments) : void {}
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

	class TestBook extends \Tachyon\Providers\AddressBook\PdoAddressBook
	{
		public ?array $dav = ['unset'];
		public function __construct() {}
		public function IsSupported() : bool { return true; }
		public function SetEmail(string $sEmail) : bool { return true; }
		public function setDAVClientConfig(?array $aConfig) { $this->dav = $aConfig; }
	}

	class MemoryStorage implements \Tachyon\Providers\Storage\IStorage
	{
		public function __construct(public ?string $value) {}
		public function Put($mAccount, int $iStorageType, string $sKey, string $sValue) : bool { return false; }
		public function Get($mAccount, int $iStorageType, string $sKey, $mDefault = false) { return $this->value ?? $mDefault; }
		public function Clear($mAccount, int $iStorageType, string $sKey) : bool { return false; }
		public function IsLocal() : bool { return true; }
	}

	class TestActions extends \Tachyon\Actions
	{
		public TestBook $book;
		public ?string $stored = null;
		public function StorageProvider() : \Tachyon\Providers\Storage
		{
			return new \Tachyon\Providers\Storage(new MemoryStorage($this->stored));
		}
		public function syncSettings(\Tachyon\Model\Account $oAccount) : array { return $this->contactsSyncSettings($oAccount); }
		public int $error = \Tachyon\Notifications::CryptKeyError;
		public function __construct() { $this->book = new TestBook(); }
		public function GetCapa(string $sName, ?\Tachyon\Model\Account $oAccount = null) : bool { return true; }
		protected function fabrica(string $sName, ?\Tachyon\Model\Account $oAccount = null) { return $this->book; }
		protected function GetMainEmail(\Tachyon\Model\Account $oAccount) { return 'user@example.com'; }
		protected function getContactsSyncData(\Tachyon\Model\Account $oAccount) : ?array
		{
			throw new \Tachyon\Exceptions\ClientException($this->error);
		}
		public function getAccountFromToken(bool $bThrowExceptionOnFalse = true) : ?\Tachyon\Model\Account
		{
			return (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
		}
		protected function requireDavSync(string $sSection) : void {}
	}
	$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();

	$actions = new TestActions();
	$provider = $actions->AddressBookProvider($account);
	check($provider->IsActive(), 'a locked CryptKey drops the address book');
	check(null === $actions->book->dav, 'sync is not turned off while the CryptKey is locked');

	try {
		$actions->DoContactsSync();
		check(false, 'a sync with a locked CryptKey does not ask for the key');
	} catch (\Tachyon\Exceptions\ClientException $e) {
		check(\Tachyon\Notifications::CryptKeyError === $e->getCode(), 'a sync with a locked CryptKey fails with '.$e->getCode().', not 111');
	}

	// Other errors still go the old way
	$actions = new TestActions();
	$actions->error = \Tachyon\Notifications::ContactsSyncError;
	check(!$actions->AddressBookProvider($account)->IsActive(), 'another error keeps the address book');

	// AppData's view of the sync settings while the key is locked
	$actions = new TestActions();
	$actions->stored = json_encode(['Mode' => 1, 'Url' => 'https://dav.example.com/', 'User' => 'user',
		'Password' => 'sealed', 'PasswordHMAC' => 'hmac']);
	$data = $actions->syncSettings($account);
	check(1 === $data['Mode'] && 'https://dav.example.com/' === $data['Url'] && 'user' === $data['User'],
		'the sync settings are lost while the CryptKey is locked: '.json_encode($data));
	check(\Tachyon\Actions::APP_DUMMY === $data['Password'] && !isset($data['PasswordHMAC']), 'the stored password is shown');
	$actions->stored = json_encode(['Enable' => true, 'Url' => 'https://dav.example.com/', 'User' => 'user']);
	check(1 === $actions->syncSettings($account)['Mode'], 'an old record (Enable) loses its mode');
	$actions->stored = null;
	check(['Mode' => 0, 'Url' => '', 'User' => '', 'Password' => ''] === $actions->syncSettings($account), 'no record');
	$actions->error = \Tachyon\Notifications::ContactsSyncError;
	try {
		$actions->syncSettings($account);
		check(false, 'another error is swallowed');
	} catch (\Tachyon\Exceptions\ClientException $e) {
		check(\Tachyon\Notifications::ContactsSyncError === $e->getCode(), 'another error becomes '.$e->getCode());
	}

	echo "contacts-cryptkey-locked: ok\n";
}
