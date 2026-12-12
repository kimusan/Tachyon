<?php

// Run with: php test/cache-prefix-addresses.php
// The cache drivers keep only [a-zA-Z0-9_] of an account's prefix, so
// a.b@example.com, a-b@example.com and a_b@example.com shared one cache.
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

$dir = sys_get_temp_dir().'/cache-prefix-'.getmypid();
register_shutdown_function(static fn() => exec('rm -rf '.escapeshellarg($dir)));

// The prefix Actions::Cacher() gives the driver of an account
$src = file_get_contents(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/Tachyon/Actions.php');
preg_match('/\$oDriver->setPrefix\((.*)\);/', $src, $m);
$prefix = match (trim($m[1] ?? '')) {
	'$sKey' => fn(string $email) => $email,
	'static::cachePrefix($sKey)' => fn(string $email) => (new ReflectionMethod(\Tachyon\Actions::class, 'cachePrefix'))->invoke(null, $email),
};

$caches = [];
foreach (['a.b@example.com', 'a-b@example.com', 'a_b@example.com'] as $email) {
	$driver = new \MailSo\Cache\Drivers\File($dir);
	$driver->setPrefix($prefix($email));
	$driver->Set('threads', $email);
	$caches[$email] = $driver;
}
foreach ($caches as $email => $driver) {
	check($email === $driver->Get('threads'), "{$email} reads another account's cache entry");
}
check('' === $prefix(''), 'no account, no prefix');

echo "cache-prefix-addresses: ok\n";
