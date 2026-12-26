<?php

// Run with: php test/admin-totp-guessing.php
// The admin login's TOTP code had no attempt limit and no replay check: with the
// admin password known, parallel requests got around the fault delay and could
// guess the code, and an accepted code stayed valid for about 90 seconds.
define('APP_VERSION', 'test');
define('APP_SALT', 'salt-of-this-install');
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/admin-totp-guessing-'.getmypid().'/');
define('APP_CONFIGURATION_NAME', 'application.ini');
mkdir(APP_PRIVATE_DATA);
register_shutdown_function(static fn() => exec('rm -rf '.escapeshellarg(APP_PRIVATE_DATA)));
$_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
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

$secret = \Tachyon\Util\TOTP::CreateSecret();
// The code of the current time step, computed as an authenticator app does
$key = (new ReflectionMethod(\Tachyon\Util\TOTP::class, 'Base32Decode'))->invoke(null, $secret);
$code = function (int $offset = 0) use ($key): string {
	$hm = hash_hmac('sha1', str_pad(pack('N*', intdiv(time(), 30) + $offset), 8, "\x00", STR_PAD_LEFT), $key, true);
	$value = unpack('N', substr($hm, ord(substr($hm, -1)) & 0x0F, 4))[1] & 0x7FFFFFFF;
	return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
};

$actions = (new ReflectionClass(\Tachyon\ActionsAdmin::class))->newInstanceWithoutConstructor();
$config = new \Tachyon\Config\Application;
$config->Set('cache', 'path', APP_PRIVATE_DATA.'cache/');
$config->Set('login', 'fault_delay', 0);
$config->Set('logs', 'enable', false);
$config->Set('security', 'admin_login', 'admin');
$config->Set('security', 'admin_password', password_hash('secret', PASSWORD_DEFAULT));
$config->Set('security', 'admin_totp', $secret);
(new ReflectionProperty(\Tachyon\Actions::class, 'oConfig'))->setValue($actions, $config);

// Whether the login gets past the password and the code
$login = function (string $totp) use ($actions): bool {
	(new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams'))
		->setValue($actions, ['Login' => 'admin', 'Password' => 'secret', 'TOTP' => $totp]);
	try {
		@$actions->DoAdminLogin();
	} catch (\Tachyon\Exceptions\ClientException $e) {
		if (\Tachyon\Notifications::AuthError === $e->getCode()) {
			return false;
		}
	} catch (\Throwable $e) {
		// Past the checks: what follows a login needs more than this test sets up
	}
	return true;
};

$current = $code();
check($login($current), 'the current code is refused');
check(!$login($current), 'the same code is accepted twice');

// Five wrong codes lock the code, correct or not
$wrong = $code(1) === '000000' ? '000001' : '000000';
for ($i = 0; $i < 5; ++$i) {
	check(!$login($wrong), 'a wrong code is accepted');
}
check(!$login($code(1)), 'a correct code is accepted after five wrong ones');

echo "admin-totp-guessing: ok\n";
