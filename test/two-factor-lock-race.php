<?php

// Run with: php test/two-factor-lock-race.php
// Wrong codes sent in parallel each count towards the lockout: the check reads
// the record again under a per-account lock and saves it before letting go.
define('APP_VERSION', 'test');
define('APP_SALT', 'salt-of-this-install');
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/two-factor-lock-race-'.getmypid().'/');
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});
require dirname(__DIR__).'/plugins/two-factor-auth/index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

class MemoryStorage implements \Tachyon\Providers\Storage\IStorage
{
	public array $data = [];
	/** Runs after a Get has returned its value: another request's work. */
	public ?Closure $afterGet = null;
	public ?Closure $onPut = null;
	public function Put($mAccount, int $iStorageType, string $sKey, string $sValue) : bool
	{
		$this->onPut && ($this->onPut)();
		$this->data[$mAccount->Email()] = $sValue;
		return true;
	}
	public function Get($mAccount, int $iStorageType, string $sKey, $mDefault = false)
	{
		$v = $this->data[$mAccount->Email()] ?? $mDefault;
		if ($f = $this->afterGet) {
			$this->afterGet = null;
			$f();
		}
		return $v;
	}
	public function Clear($mAccount, int $iStorageType, string $sKey) : bool { unset($this->data[$mAccount->Email()]); return true; }
	public function IsLocal() : bool { return true; }
}

class TestTwoFactor extends TwoFactorAuthPlugin
{
	public MemoryStorage $store;
	public \Tachyon\Model\MainAccount $account;
	public array $log = [];
	public int $authFailures = 0;
	protected function StorageProvider() : \Tachyon\Providers\Storage { return new \Tachyon\Providers\Storage($this->store); }
	protected function getMainAccountFromToken() : \Tachyon\Model\MainAccount { return $this->account; }
	protected function logAuthFailure(\Tachyon\Model\MainAccount $oAccount) : void { ++$this->authFailures; }
	protected function Logger() : \MailSo\Log\Logger
	{
		return new class ($this->log) extends \MailSo\Log\Logger {
			public function __construct(private array &$lines) { parent::__construct(false); }
			public function Write(string $sDesc, int $iType = \LOG_INFO, string $sName = '', bool $bDiplayCrLf = false) : bool { $this->lines[] = $sDesc; return true; }
		};
	}
}

$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, 'user@example.com');

$actions = (new ReflectionClass(\Tachyon\Actions::class))->newInstanceWithoutConstructor();
$manager = (new ReflectionClass(\Tachyon\Plugins\Manager::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\Tachyon\Plugins\Manager::class, 'oActions'))->setValue($manager, $actions);
$params = new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams');

$plugin = new TestTwoFactor();
(new ReflectionProperty(\Tachyon\Plugins\AbstractPlugin::class, 'oPluginManager'))->setValue($plugin, $manager);
$config = new \Tachyon\Config\Plugin('two-factor-auth', $plugin->configMapping());
$config->Set('plugin', 'otp_issuer', 'Webmail');
$plugin->SetPluginConfig($config);
$plugin->store = new MemoryStorage;
$plugin->account = $account;

is_dir(APP_PRIVATE_DATA) || mkdir(APP_PRIVATE_DATA);
register_shutdown_function(static function () {
	array_map('unlink', glob(APP_PRIVATE_DATA.'*.lock'));
	@rmdir(APP_PRIVATE_DATA);
});

$call = function (string $action, array $values = []) use ($plugin, $actions, $params) {
	$params->setValue($actions, $values);
	return $plugin->{$action}()['Result'];
};
$login = function (string $code) use ($plugin, $actions, $params, $account) {
	$params->setValue($actions, ['totp_code' => $code]);
	try {
		$plugin->DoLogin($account);
		return true;
	} catch (\Tachyon\Exceptions\ClientException $e) {
		return 'refused';
	}
};
$code = fn (string $secret, int $offset = 0) => TwoFactorAuthTotpSlice::code($secret, intdiv(time(), 30) + $offset);
$failures = fn () => json_decode($plugin->store->data['user@example.com'], true);

$secret = $call('DoCreateTwoFactorSecret')['Secret'];
check(true === $call('DoVerifyTwoFactorCode', ['Code' => $code($secret, -1)]), 'a valid test code is refused');
check(true === $call('DoEnableTwoFactor', ['Enable' => '1']), 'not enabled');

// Four wrong codes from parallel requests land after this login read the
// record (DoLogin's loadRecord) and before it checks its own code.
$plugin->store->afterGet = function () use ($plugin) {
	$a = json_decode($plugin->store->data['user@example.com'], true);
	$a['Failures'] = array_fill(0, 4, time());
	$plugin->store->data['user@example.com'] = json_encode($a);
};
check('refused' === $login('000000'), 'a wrong code logs in');
$a = $failures();
check(!empty($a['LockedUntil']) && $a['LockedUntil'] > time(),
	'the parallel failures were overwritten: '.count($a['Failures'] ?? []).' failure(s) stored, no lock');
check('refused' === $login($code($secret)), 'a valid code goes through the lock');

// The record is saved while the lock is held.
$a['LockedUntil'] = 0;
$plugin->store->data['user@example.com'] = json_encode($a);
$held = null;
$plugin->store->onPut = function () use (&$held, $account) {
	$r = fopen(TwoFactorAuthPlugin::lockFile($account), 'c');
	$held = !flock($r, LOCK_EX | LOCK_NB);
	fclose($r);
};
$login('000000');
check(true === $held, 'the record is saved without the lock');

echo "two-factor-lock-race: ok\n";
