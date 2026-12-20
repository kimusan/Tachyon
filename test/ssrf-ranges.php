<?php

// Run with: php test/ssrf-ranges.php (needs no network: only IP literals)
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

$Request = 'Tachyon\\Util\\HTTP\\Request';
$public = fn(string $host) => $Request::URIHasPublicHost("http://{$host}/x.png");

foreach (['100.64.0.1', '100.100.100.200', '100.127.255.254', '192.0.0.1', '198.18.0.1',
	'198.19.255.254', '224.0.0.1', '239.255.255.250', '[fec0::1]', '[ff02::1]',
	'127.0.0.1', '10.0.0.1', '169.254.169.254', '[::1]', '[fc00::1]', '[::ffff:100.64.0.1]',
	// 6to4 (RFC 3056) carries the IPv4 address in bytes 2 to 5
	'[2002:7f00:1::1]', '[2002:a00:5::]', '[2002:a9fe:a9fe::]', '[2002:6440:1::]'] as $host) {
	check(!$public($host), "{$host} treated as public");
}
foreach (['100.63.255.255', '100.128.0.1', '198.17.255.255', '198.20.0.1', '8.8.8.8',
	'[2001:4860:4860::8888]',
	// 6to4 wrapping a public address stays reachable
	'[2002:808:808::]'] as $host) {
	check($public($host), "{$host} wrongly blocked");
}

// The server's own addresses. With --network=none only loopback exists, so
// hand the cache an address to stand for this host's public IP.
$prop = new ReflectionProperty($Request, 'aLocalAddresses');
$prop->setValue(null, [inet_pton('203.0.113.7'), inet_pton('2001:db8:1::53')]);
check(!$public('203.0.113.7'), "the server's own IPv4 address treated as public");
check(!$public('[2001:db8:1::53]'), "the server's own IPv6 address treated as public");
check($public('203.0.113.8'), 'a neighbouring address wrongly blocked');

// The warning says why a host was refused, since the server's own address is
// public and "not a public IP" sent people looking in the wrong place
defined('APP_VERSION') || define('APP_VERSION', 'test');
$warning = function (string $host, string $hint = ''): string {
	$HTTP = Tachyon\Util\HTTP\Request::factory('socket');
	$HTTP->block_private_ips = true;
	$HTTP->private_ip_hint = $hint;
	$message = '';
	set_error_handler(function (int $no, string $str) use (&$message): bool {
		$message = $str;
		return true;
	});
	check(!$HTTP->canFetchURI("http://{$host}/x"), "{$host} fetched");
	restore_error_handler();
	return $message;
};
check($warning('203.0.113.7') === 'URI host is an address of this server itself for http://203.0.113.7/x',
	'own address warning: ' . $warning('203.0.113.7'));
check($warning('10.0.0.1', ' (hint)') === 'URI host is not a public IP for http://10.0.0.1/x (hint)',
	'private address warning: ' . $warning('10.0.0.1', ' (hint)'));

echo "ssrf-ranges: ok\n";
