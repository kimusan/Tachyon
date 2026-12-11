<?php

// Run with: php test/http-tls-verify.php (needs the openssl command)
// Outgoing HTTPS (image proxy, avatars, HIBP, keyservers, recaptcha, DeepL,
// the Hestia and cPanel password drivers, OAuth2 token exchange) did not check
// the server's certificate. Against a local TLS server with a self-signed
// certificate: refused by default, accepted with [ssl] cafile naming it or
// with verify_certificate off.
namespace Tachyon {
	abstract class Api
	{
		public static array $ssl = [];
		public static function Config() : object
		{
			return new class {
				public function Get(string $section, string $key, $default = null)
				{
					return 'ssl' === $section && \array_key_exists($key, Api::$ssl) ? Api::$ssl[$key] : $default;
				}
			};
		}
	}
}

namespace {
define('APP_VERSION', 'test');
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/');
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

use Tachyon\Api;
use Tachyon\Util\HTTP\Request;

$dir = sys_get_temp_dir().'/http-tls-verify-'.getmypid();
mkdir($dir);
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
	\is_resource($server) && proc_terminate($server);
	exec('rm -rf '.escapeshellarg($dir));
});

exec('openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost'
	.' -addext subjectAltName=DNS:localhost,IP:127.0.0.1'
	." -keyout {$dir}/key.pem -out {$dir}/cert.pem 2>/dev/null", $out, $rc);
check(0 === $rc, 'openssl req failed');

$port = 20000 + getmypid() % 20000;
$server = proc_open(['openssl', 's_server', '-quiet', '-www', '-accept', "127.0.0.1:{$port}",
	'-cert', "{$dir}/cert.pem", '-key', "{$dir}/key.pem"],
	[0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); ++$i) {
	usleep(100000);
}

$fetch = static function (string $type) use ($port) : bool {
	try {
		$response = Request::factory($type)->doRequest('GET', "https://localhost:{$port}/");
		return $response && 200 === $response->status;
	} catch (\Throwable $e) {
		return false;
	}
};

foreach (['curl', 'socket'] as $type) {
	Api::$ssl = [];
	check(!$fetch($type), "{$type}: a certificate no CA vouches for is refused");
	Api::$ssl = ['cafile' => "{$dir}/cert.pem"];
	check($fetch($type), "{$type}: accepted when [ssl] cafile names it");
	Api::$ssl = ['verify_certificate' => false];
	check($fetch($type), "{$type}: accepted with [ssl] verify_certificate off");
}

// The bundled OAuth2 client: checked even without a certificate file
class OAuth2Options extends \OAuth2\Client
{
	public function options() : array
	{
		return $this->tlsOptions();
	}
}
$options = (new OAuth2Options('id', 'secret'))->options();
check(true === ($options[CURLOPT_SSL_VERIFYPEER] ?? null) && 2 === ($options[CURLOPT_SSL_VERIFYHOST] ?? null),
	'OAuth2 client: certificate checked without a certificate file');
check(!isset($options[CURLOPT_CAINFO]) && !isset($options[CURLOPT_CAPATH]), 'OAuth2 client: system CAs without [ssl] cafile');
Api::$ssl = ['cafile' => "{$dir}/cert.pem", 'verify_certificate' => false];
$options = (new OAuth2Options('id', 'secret'))->options();
check("{$dir}/cert.pem" === ($options[CURLOPT_CAINFO] ?? null), 'OAuth2 client: [ssl] cafile is not used');
check(true === $options[CURLOPT_SSL_VERIFYPEER], 'OAuth2 client: verify_certificate off turns checking off');
Api::$ssl = ['capath' => $dir];
$options = (new OAuth2Options('id', 'secret'))->options();
check($dir === ($options[CURLOPT_CAPATH] ?? null), 'OAuth2 client: [ssl] capath is not used');
Api::$ssl = [];

// cPanel password driver
require_once dirname(__DIR__).'/plugins/change-password-cpanel/jsonapi.php';
$cpanel = new \cPanel\jsonapi('127.0.0.1');
$tls = (new ReflectionMethod($cpanel, 'curl_tls_options'));
$options = $tls->invoke($cpanel);
check(true === $options[CURLOPT_SSL_VERIFYPEER] && 2 === $options[CURLOPT_SSL_VERIFYHOST], 'cPanel: checked by default');
$cpanel->set_tls_verification(true, "{$dir}/cert.pem");
check("{$dir}/cert.pem" === ($tls->invoke($cpanel)[CURLOPT_CAINFO] ?? null), 'cPanel: [ssl] cafile is not used');
$cpanel->set_tls_verification(true, $dir);
check($dir === ($tls->invoke($cpanel)[CURLOPT_CAPATH] ?? null), 'cPanel: [ssl] capath is not used');
$cpanel->set_tls_verification(false);
check(false === $tls->invoke($cpanel)[CURLOPT_SSL_VERIFYPEER], 'cPanel: verify_certificate off is respected');

echo "http-tls-verify: OK\n";
}
