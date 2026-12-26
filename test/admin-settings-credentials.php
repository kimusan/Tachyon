<?php

// Run with: php test/admin-settings-credentials.php
// AdminSettingsSet wrote every key it was sent, admin_password, admin_login and
// admin_totp included, without the current password AdminPasswordUpdate asks
// for: a stolen admin session could set its own password and keep the panel.
// AdminSettingsGet also handed out the password hash and the TOTP secret.
define('APP_VERSION', 'test');
define('APP_SALT', 'salt-of-this-install');
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/admin-settings-credentials-'.getmypid().'/');
define('APP_CONFIGURATION_NAME', 'application.ini');
mkdir(APP_PRIVATE_DATA.'configs', 0777, true);
register_shutdown_function(static fn() => exec('rm -rf '.escapeshellarg(APP_PRIVATE_DATA)));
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

$actions = (new ReflectionClass(\Tachyon\ActionsAdmin::class))->newInstanceWithoutConstructor();
$config = new \Tachyon\Config\Application;
$hash = password_hash('secret', PASSWORD_DEFAULT);
$config->Set('security', 'admin_login', 'admin');
$config->Set('security', 'admin_password', $hash);
$config->Set('security', 'admin_totp', 'JBSWY3DPEHPK3PXP');
(new ReflectionProperty(\Tachyon\Actions::class, 'oConfig'))->setValue($actions, $config);
$params = new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams');

$params->setValue($actions, ['config' => [
	'security' => [
		'admin_login' => 'mallory',
		'admin_password' => password_hash('mallory', PASSWORD_DEFAULT),
		'admin_totp' => '',
		'allow_admin_panel' => true
	],
	'webmail' => ['title' => 'Changed']
]]);
$actions->DoAdminSettingsSet();
check('admin' === $config->Get('security', 'admin_login'), 'AdminSettingsSet changed admin_login');
check($hash === $config->Get('security', 'admin_password'), 'AdminSettingsSet changed admin_password');
check('JBSWY3DPEHPK3PXP' === $config->Get('security', 'admin_totp'), 'AdminSettingsSet changed admin_totp');
check('Changed' === $config->Get('webmail', 'title'), 'AdminSettingsSet no longer writes other keys');

$get = json_encode($actions->DoAdminSettingsGet());
check(!str_contains($get, $hash) && !str_contains($get, 'JBSWY3DPEHPK3PXP'),
	'AdminSettingsGet hands out the admin password hash or TOTP secret');

echo "admin-settings-credentials: ok\n";
