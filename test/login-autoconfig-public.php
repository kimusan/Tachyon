<?php

/**
 * Run with `php test/login-autoconfig-public.php`.
 * login-autoconfig looked up any domain typed on the login form, before any
 * password check: the lookups (GET with redirects, POST to the SRV host and
 * port) could reach the server's own network, and the servers found were
 * saved as a permanent domain configuration. A local HTTP server stands in
 * for an internal service; nothing leaves the host.
 */

// Log and Api need the whole application. Stand-ins, declared before the
// autoloader could load the real classes; Config returns defaults.
namespace Tachyon\Util {
	abstract class Log
	{
		public static array $lines = [];
		public static function __callStatic(string $name, array $arguments) : void
		{
			static::$lines[] = $name . ': ' . \implode(' ', $arguments);
		}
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
	define('APP_VERSION', 'test');
	define('APP_SALT', 'login-autoconfig-public');
	// Nothing is saved: the plugin settings are set in memory
	define('APP_PRIVATE_DATA', sys_get_temp_dir() . '/login-autoconfig-public-nothing/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__) . '/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base . 'tachyon_util/' . strtolower(str_replace('\\', '/', substr($class, 13))) . '.php'
			: $base . str_replace('\\', '/', $class) . '.php';
		if (is_file($file)) {
			require_once $file;
		}
	});

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			fwrite(STDERR, "FAIL: $message\n");
			exit(1);
		}
	}

	$Autoconfig = \Tachyon\Providers\Domain\Autoconfig::class;
	$sSrc = file_get_contents(dirname(__DIR__) . '/tachyon/v/0.0.0/app/libraries/Tachyon/Providers/Domain/Autoconfig.php');
	check(!preg_match('/file_get_contents\(\$url/', $sSrc), 'discovery still fetches with file_get_contents()');
	check(method_exists($Autoconfig, 'publicServers'), 'the mail servers found are not checked');

	// The mail servers found
	$servers = fn(string $host, $port = 993) => [
		'incomingServer' => [['hostname' => $host, 'port' => (string) $port]],
		'outgoingServer' => [['hostname' => '93.184.215.14', 'port' => '465']],
	];
	check($Autoconfig::publicServers($servers('93.184.215.14')), 'a public IMAP server is refused');
	check($Autoconfig::publicServers($servers('2606:2800:21f:cb07:6820:80da:af6b:8b2c', 143)), 'a public IPv6 IMAP server is refused');
	// Without a network the name lookup for localhost warns
	set_error_handler(fn() => true, E_WARNING);
	foreach (['127.0.0.1', '10.0.0.5', '169.254.169.254', '::1', '::ffff:127.0.0.1', '0x7f000001', 'localhost'] as $sHost) {
		check(!$Autoconfig::publicServers($servers($sHost)), "the IMAP server {$sHost} is accepted");
	}
	restore_error_handler();
	check(!$Autoconfig::publicServers($servers("93.184.215.14\r\nA1 LOGOUT")), 'a host name with a line break is accepted');
	foreach ([0, 70000, '993x', ''] as $mPort) {
		check(!$Autoconfig::publicServers($servers('93.184.215.14', $mPort)), "port {$mPort} is accepted");
	}
	$aNested = $servers('93.184.215.14');
	$aNested['outgoingServer'][0]['hostname'] = ['127.0.0.1'];
	check(!$Autoconfig::publicServers($aNested), 'a host that is not a string is accepted');

	// The lookups. An internal service on 127.0.0.1, which an admin may still
	// use from the domain editor, and the login form may not.
	$iPort = 0;
	$sDocRoot = sys_get_temp_dir() . '/login-autoconfig-public-' . getmypid();
	mkdir($sDocRoot);
	file_put_contents($sDocRoot . '/router.php', '<?php
		$p = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
		if ("/same" === $p) { header("Location: /config", true, 302); return true; }
		if ("/other" === $p) { header("Location: http://127.0.0.2:" . $_SERVER["SERVER_PORT"] . "/config", true, 302); return true; }
		echo "<clientConfig>" . $_SERVER["REQUEST_METHOD"] . "</clientConfig>";
		return true;');
	for ($i = 0; $i < 20 && !$iPort; ++$i) {
		$iTry = random_int(20000, 60000);
		$rServer = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$iTry}", $sDocRoot . '/router.php'],
			[1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $aPipes);
		for ($j = 0; $j < 50; ++$j) {
			if ($r = @fsockopen('127.0.0.1', $iTry, $e, $s, 0.1)) {
				fclose($r);
				$iPort = $iTry;
				break;
			}
			usleep(50000);
		}
		$iPort || proc_terminate($rServer);
	}
	check(0 < $iPort, 'no local HTTP server');
	register_shutdown_function(function () use ($rServer, $sDocRoot) {
		proc_terminate($rServer);
		@unlink($sDocRoot . '/router.php');
		@rmdir($sDocRoot);
	});

	$oFetch = new ReflectionMethod($Autoconfig, 'fetch');
	$oPublicOnly = new ReflectionProperty($Autoconfig, 'bPublicOnly');
	$fetch = function (string $url, ?string $body, bool $bPublicOnly) use ($oFetch, $oPublicOnly) {
		$oPublicOnly->setValue(null, $bPublicOnly);
		set_error_handler(fn() => true, E_USER_WARNING);
		try {
			return $oFetch->invoke(null, $url, $body);
		} finally {
			restore_error_handler();
			$oPublicOnly->setValue(null, false);
		}
	};
	$sBase = "http://127.0.0.1:{$iPort}";
	check('<clientConfig>GET</clientConfig>' === $fetch("{$sBase}/config", null, false), 'the admin lookup no longer works');
	check('<clientConfig>POST</clientConfig>' === $fetch("{$sBase}/autodiscover", '<x/>', false), 'the admin autodiscover POST no longer works');
	check('<clientConfig>GET</clientConfig>' === $fetch("{$sBase}/same", null, false), 'a redirect on the same host is not followed');
	check(null === $fetch("{$sBase}/other", null, false), 'a redirect to another host is followed');
	check(null === $fetch("{$sBase}/config", null, true), 'the login form reaches a service on 127.0.0.1 with GET');
	check(null === $fetch("{$sBase}/autodiscover", '<x/>', true), 'the login form reaches a service on 127.0.0.1 with POST');
	check(null === $fetch("https://127.0.0.1:{$iPort}/config", null, true), 'the login form reaches 127.0.0.1 over https');

	// The plugin looks up only the domains the admin listed
	require dirname(__DIR__) . '/plugins/login-autoconfig/index.php';
	$plugin = function (string $sDomains) : LoginAutoconfigPlugin {
		$oPlugin = new LoginAutoconfigPlugin();
		$oConfig = new \Tachyon\Config\Plugin('login-autoconfig', $oPlugin->ConfigMap(true));
		$oConfig->Set('plugin', 'domains', $sDomains);
		(new ReflectionProperty(\Tachyon\Plugins\AbstractPlugin::class, 'oPluginConfig'))->setValue($oPlugin, $oConfig);
		return $oPlugin;
	};
	// The plugin here has no manager: reaching for the domain provider, the
	// first step of a lookup, throws
	$looksUp = function (LoginAutoconfigPlugin $oPlugin, string $sEmail) : bool {
		try {
			$oPlugin->detect($sEmail);
			return false;
		} catch (\Error $e) {
			return true;
		}
	};
	check(!$looksUp($plugin(''), 'victim@attacker.example'), 'with no domains listed, any domain is looked up');
	check(!$looksUp($plugin('example.com'), 'user@attacker.example'), 'an unlisted domain is looked up');
	check($looksUp($plugin('example.com'), 'user@Example.COM'), 'a listed domain is not looked up');
	check($looksUp($plugin("example.com\n*.example.org"), 'user@mail.example.org'), 'a wildcard entry does not match');
	check(!$looksUp($plugin('*.example.org'), 'user@mail.example.org.attacker.example'), 'a wildcard entry matches another domain');
	check($looksUp($plugin('*'), 'user@attacker.example'), '"*" does not match every domain');

	// What a lookup set up stays only once a login with it worked
	$oPlugin = $plugin('example.com');
	$oNew = new ReflectionProperty($oPlugin, 'sNewDomain');
	$account = fn(string $sDomain) => new class(\Tachyon\Model\Domain::fromArray($sDomain, ['imapHost' => '93.184.215.14', 'imapPort' => 993,
		'imapSecure' => 1, 'sieveHost' => '', 'sievePort' => 0, 'sieveSecure' => 0, 'smtpHost' => '93.184.215.14',
		'smtpPort' => 465, 'smtpSecure' => 1, 'whiteList' => ''])) extends \Tachyon\Model\MainAccount {
		public function __construct(private \Tachyon\Model\Domain $oTestDomain) {}
		public function Domain() : ?\Tachyon\Model\Domain { return $this->oTestDomain; }
	};
	$oNew->setValue($oPlugin, 'example.com');
	$oPlugin->loggedIn($account('example.com'), null, false);
	check('example.com' === $oNew->getValue($oPlugin), 'a failed login keeps the new domain configuration');
	$oPlugin->loggedIn($account('other.example'), null, true);
	check('example.com' === $oNew->getValue($oPlugin), 'a login on another domain keeps the new domain configuration');
	$oPlugin->loggedIn($account('example.com'), null, true);
	check('' === $oNew->getValue($oPlugin), 'a working login does not keep the new domain configuration');
	$sPlugin = file_get_contents(dirname(__DIR__) . '/plugins/login-autoconfig/index.php');
	check(str_contains($sPlugin, "'imap.after-login'") && str_contains($sPlugin, '->Delete($sDomain)'),
		'the new domain configuration is not removed when no login works');
	check(str_contains($sPlugin, 'discover($sEmail, true)'), 'the login form lookup is not limited to public addresses');

	echo "login-autoconfig-public: ok\n";
}
