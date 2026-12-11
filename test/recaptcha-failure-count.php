<?php

// Run with: php test/recaptcha-failure-count.php
// recaptcha counted failed logins per browser token only, a cookie: a client
// that drops its cookies never reached the limit. Failures from one client
// address now count as well.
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
	define('APP_VERSION', 'test');
	define('APP_SALT', 'salt-of-this-install');
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/recaptcha-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/recaptcha/index.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	class MemoryCache extends \MailSo\Cache\CacheClient
	{
		public array $data = [];
		public function __construct() {}
		public function IsInited() : bool { return true; }
		public function Get(string $sKey, bool $bClearAfterGet = false) : ?string { return $this->data[$sKey] ?? null; }
		public function Set(string $sKey, string $sValue) : bool { $this->data[$sKey] = $sValue; return true; }
		public function Delete(string $sKey) : self { unset($this->data[$sKey]); return $this; }
	}

	// The browser token and client address come from the request
	class TestRecaptcha extends RecaptchaPlugin
	{
		public static string $token = '', $ip = '';
		public static ?MemoryCache $cache = null;
		protected function cacher() : ?\MailSo\Cache\CacheClient { return static::$cache; }
		protected function connectionToken() : string { return static::$token; }
		protected function clientIp() : string { return static::$ip; }
	}

	$plugin = new TestRecaptcha();
	$config = new \Tachyon\Config\Plugin('recaptcha', (fn() => $this->configMapping())->call($plugin));
	$config->Set('plugin', 'error_limit', 3);
	$plugin->SetPluginConfig($config);
	TestRecaptcha::$cache = new MemoryCache();
	$captcha = function () use ($plugin) : bool {
		$aConfig = [];
		$plugin->FilterAppDataPluginSection(false, false, $aConfig);
		return $aConfig['show_captcha_on_login'];
	};
	$fail = function () use ($plugin) : array {
		$aResponse = ['Result' => false];
		$plugin->AfterLogin($aResponse);
		return $aResponse;
	};

	// Every try with a new cookie, from one address
	TestRecaptcha::$ip = '192.0.2.10';
	TestRecaptcha::$token = 'browser-0';
	check(!$captcha(), 'a captcha before any failure');
	foreach ([1, 2] as $i) {
		TestRecaptcha::$token = "browser-{$i}";
		$fail();
	}
	TestRecaptcha::$token = 'browser-3';
	check(!empty($fail()['Captcha']), 'the third failure from one address, each with a new cookie, asks for no captcha');
	TestRecaptcha::$token = 'browser-4';
	check($captcha(), 'a new cookie from that address gets no captcha');

	// Another address with its own browser is not affected
	TestRecaptcha::$ip = '198.51.100.20';
	TestRecaptcha::$token = 'browser-5';
	check(!$captcha(), 'another address gets a captcha');

	// A working login clears the count of its browser and address
	TestRecaptcha::$ip = '192.0.2.10';
	TestRecaptcha::$token = 'browser-4';
	$aResponse = ['Result' => true];
	$plugin->AfterLogin($aResponse);
	check(!$captcha(), 'a working login does not clear the count');

	echo "recaptcha-failure-count: ok\n";
}
