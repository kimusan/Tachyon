<?php

// Run with: php test/plugin-wildcard-lists.php
// The plugins' address matcher matches whole addresses, ignoring case, and
// black-list/white-list check the account's final address.
define('APP_VERSION', 'test');
// Plugin configs are only held in memory here, nothing is written
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/plugin-wildcard-lists-'.getmypid().'/');
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});
require dirname(__DIR__).'/plugins/black-list/index.php';
require dirname(__DIR__).'/plugins/white-list/index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$match = fn (string $s, string $list) => \Tachyon\Plugins\Helper::ValidateWildcardValues($s, $list);

check($match('x@domain1.com', '*@domain1.com'), 'a wildcard entry misses its own domain');
check(!$match('x@domain1.com.example.net', '*@domain1.com'), 'a wildcard entry matches a longer domain');
check(!$match('xboss@example.com', 'boss*'), 'a wildcard entry matches in the middle');
check($match('boss@example.com', 'boss*'), 'a trailing wildcard misses');
check($match('User@Domain2.com', 'user@domain2.com'), 'an exact entry is case-sensitive');
check($match('X@DOMAIN1.COM', '*@domain1.com'), 'a wildcard entry is case-sensitive');
check(!$match('user@domain2.community', 'user@domain2.com'), 'an exact entry matches a longer address');
check($match('mail.example.com', 'a.example.org *.example.com'), 'the second entry is not tried');
check(!$match('mail.example.com.evil.net', '*.example.com'), 'a wildcard domain matches a foreign domain');

// The lists act on the account, after the default domain and mappings.
$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, 'user@domain1.com');

$hooks = function (\Tachyon\Plugins\AbstractPlugin $plugin) {
	$manager = new class extends \Tachyon\Plugins\Manager {
		public array $hooks = [];
		public function __construct() {}
		public function AddHook(string $sHookName, $mCallbak) : self { $this->hooks[] = $sHookName; return $this; }
	};
	(new ReflectionProperty(\Tachyon\Plugins\AbstractPlugin::class, 'oPluginManager'))->setValue($plugin, $manager);
	$plugin->Init();
	return $manager->hooks;
};
$refused = function (\Tachyon\Plugins\AbstractPlugin $plugin, string $sEmail) use ($account) {
	(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, $sEmail);
	try {
		$plugin->FilterAccount($account);
		return false;
	} catch (\Tachyon\Exceptions\ClientException $e) {
		return true;
	}
};

$black = new BlackListPlugin();
check(in_array('filter.account', $hooks($black), true), 'black-list does not check the account');
$config = new \Tachyon\Config\Plugin('black-list', (fn() => $this->configMapping())->call($black));
$config->Set('plugin', 'black_list', '*@domain1.com user@domain2.com');
$config->Set('plugin', 'exceptions', 'demo@domain1.com');
$black->SetPluginConfig($config);
check($refused($black, 'user@domain1.com'), 'a listed domain is let in');
check($refused($black, 'BadUser@Domain1.com'), 'a listed domain in other case is let in');
check($refused($black, 'User@domain2.com'), 'a listed address in other case is let in');
check(!$refused($black, 'demo@domain1.com'), 'an exception is refused');
check(!$refused($black, 'user@domain1.com.example.net'), 'a longer domain is refused');

$white = new WhiteListPlugin();
check(in_array('filter.account', $hooks($white), true), 'white-list does not check the account');
$config = new \Tachyon\Config\Plugin('white-list', (fn() => $this->configMapping())->call($white));
$config->Set('plugin', 'white_list', '*@domain1.com');
$config->Set('plugin', 'exceptions', '');
$white->SetPluginConfig($config);
check(!$refused($white, 'User@Domain1.com'), 'a listed domain in other case is refused');
check($refused($white, 'user@domain1.com.example.net'), 'a longer domain is let in');

echo "plugin-wildcard-lists: ok\n";
