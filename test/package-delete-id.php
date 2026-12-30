<?php

// Run with: php test/package-delete-id.php
// AdminPackageDelete passed its id unchecked into a path under the plugins
// folder and deleted it recursively, so an id like "../../x" deleted any
// directory the web server could write. The id now has to be a plugin name.
define('APP_VERSION', 'test');
$root = sys_get_temp_dir().'/package-delete-id-'.getmypid();
define('APP_PLUGINS_PATH', "{$root}/plugins/");
mkdir("{$root}/plugins/demo", 0777, true);
mkdir("{$root}/victim");
register_shutdown_function(static fn() => exec('rm -rf '.escapeshellarg($root)));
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

$delete = fn(string $id) => (new ReflectionMethod(\Tachyon\Util\Repository::class, 'deletePackageDir'))->invoke(null, $id);

$delete('../victim');
check(is_dir("{$root}/victim"), 'a directory outside the plugins folder was deleted');
check($delete('demo') && !is_dir("{$root}/plugins/demo"), 'a plugin folder is not deleted');

echo "package-delete-id: ok\n";
