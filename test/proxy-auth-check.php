<?php

/**
 * Run with `php test/proxy-auth-check.php`.
 * proxy-auth logs in as whoever the user header names, with the Dovecot
 * master password, so the header may only count when the authenticating
 * proxy sent the request. Real plugin and plugin config, settings saved the
 * way the admin panel saves them; no login, network or application bootstrap.
 */

// Crypt (the encrypted settings) logs through Tachyon\Util\Log and reads its
// cipher from Tachyon\Api at load time, both of which need the whole
// application. Stand-ins, declared before the autoloader could load the real
// classes; Config returns defaults.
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
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: $message\n");
		exit(1);
	}
}

spl_autoload_register(function (string $class): void {
	$base = dirname(__DIR__) . '/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base . 'tachyon_util/' . strtolower(str_replace('\\', '/', substr($class, 13))) . '.php'
		: $base . str_replace('\\', '/', $class) . '.php';
	if (is_file($file)) {
		require_once $file;
	}
});

$sData = sys_get_temp_dir() . '/proxy-auth-check-' . getmypid() . '/';
mkdir($sData . 'configs', 0700, true);
register_shutdown_function(function () use ($sData) {
	@unlink($sData . 'configs/plugin-proxy-auth.json');
	@rmdir($sData . 'configs');
	@rmdir($sData);
});
define('APP_PRIVATE_DATA', $sData);
define('APP_SALT', 'proxy-auth-check-salt');
define('APP_VERSION', 'test');
ini_set('error_log', '/dev/null');

require dirname(__DIR__) . '/plugins/proxy-auth/index.php';

$sSrc = file_get_contents(dirname(__DIR__) . '/plugins/proxy-auth/index.php');
check(!str_contains($sSrc, "'proxy_check'"), 'the check reads proxy_check, a setting that does not exist');
check(!str_contains($sSrc, 'GetClientIP(true)'), 'the check takes the client address from X-Forwarded-For');

/** A plugin with its settings saved as DoAdminPluginSettingsUpdate() saves them. */
$plugin = function (?array $aSettings) : ProxyAuthPlugin {
	// Each case starts from a fresh install
	@unlink(APP_PRIVATE_DATA . 'configs/plugin-proxy-auth.json');
	$oPlugin = new ProxyAuthPlugin();
	$oConfig = new \Tachyon\Config\Plugin('proxy-auth', $oPlugin->ConfigMap(true));
	$oPlugin->SetPluginConfig($oConfig);
	if (null !== $aSettings) {
		foreach ($oPlugin->ConfigMap(true) as $oItem) {
			$sKey = $oItem->Name();
			$oItem->SetValue($aSettings[$sKey] ?? $oConfig->Get('plugin', $sKey));
			$mValue = $oItem->Value();
			if (null !== $mValue) {
				$oItem->encrypted
					? $oConfig->setEncrypted('plugin', $sKey, $mValue)
					: $oConfig->Set('plugin', $sKey, $mValue);
			}
		}
		check($oConfig->Save(), 'saving the settings failed');
	}
	return $oPlugin;
};

$user = function (ProxyAuthPlugin $oPlugin, array $aServer) : string {
	$_SERVER = $aServer;
	check(method_exists($oPlugin, 'proxyUser'), 'no proxy check to call');
	$oMethod = new ReflectionMethod($oPlugin, 'proxyUser');
	$oMethod->setAccessible(true);
	return $oMethod->invoke($oPlugin);
};

$aSettings = [
	'master_separator' => '*',
	'master_user' => 'admin',
	'master_password' => 'secret',
	'header_name' => 'Remote-User',
	'check_proxy' => true,
	'proxy_ip' => '10.1.0.0/24 fd00::/8',
];
$oPlugin = $plugin($aSettings);

check('victim@example.com' === $user($oPlugin, ['REMOTE_ADDR' => '10.1.0.7', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'the proxy itself is refused');
check('victim@example.com' === $user($oPlugin, ['REMOTE_ADDR' => 'fd00::7', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'an IPv6 proxy address in a listed range is refused');
check('victim@example.com' === $user($oPlugin, ['REMOTE_ADDR' => '::ffff:10.1.0.7', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'an IPv4 proxy seen on a dual-stack socket is refused');
check('' === $user($oPlugin, ['REMOTE_ADDR' => '::ffff:203.0.113.5', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'an IPv4-mapped address outside the list is accepted');
check('' === $user($oPlugin, ['REMOTE_ADDR' => '203.0.113.5', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'a request from anywhere logs in as the user it names');
check('' === $user($oPlugin, [
	'REMOTE_ADDR' => '203.0.113.5',
	'HTTP_REMOTE_USER' => 'victim@example.com',
	'HTTP_X_FORWARDED_FOR' => '10.1.0.7',
	'HTTP_CLIENT_IP' => '10.1.0.7',
]), 'X-Forwarded-For or Client-IP naming a proxy address gets a client past the check');
check('' === $user($oPlugin, ['REMOTE_ADDR' => '10.1.0.7', 'HTTP_REMOTE_USER' => ' ']),
	'an empty user header from the proxy is taken as a user');
check('' === $user($oPlugin, ['REMOTE_ADDR' => '10.1.0.7']),
	'no user header from the proxy is taken as a user');

// Turning the check off is the admin's call, and it has to stick: as an
// encrypted bool it was saved as "true" whatever the admin chose
$aSettings['check_proxy'] = false;
check('victim@example.com' === $user($plugin($aSettings), ['REMOTE_ADDR' => '203.0.113.5', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'check_proxy cannot be turned off');

// Settings never saved: the example range is not a proxy anyone configured
check('' === $user($plugin(null), ['REMOTE_ADDR' => '10.1.0.7', 'HTTP_REMOTE_USER' => 'victim@example.com']),
	'unconfigured, the example proxy range is trusted');

echo "proxy-auth-check: ok\n";
}
