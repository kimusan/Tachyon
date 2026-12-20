<?php

// Run with: php test/temporary-private-dir.php
// S/MIME writes decrypted mail and mail about to be signed to files in
// <temp dir>/tachyon, and used that directory whoever had made it. On a
// shared /tmp another local user could make it first and swap the files for
// links. It is now used only when it is private to this user, the check the
// GnuPG homedir link already had; otherwise a tmp folder in the data folder.

function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

$base = sys_get_temp_dir() . '/temporary-private-' . getmypid();
mkdir($base);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($base)));

// Where Temporary puts its file, with <temp dir> $tmp and the data folder $data
function temporary(string $tmp, string $data): string
{
	return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d sys_temp_dir=' . escapeshellarg($tmp)
		. ' -r ' . escapeshellarg('define("APP_DATA_FOLDER_PATH", ' . var_export("{$data}/", true) . ');
			$_ENV["TACHYON_INCLUDE_AS_API"] = true; require ' . var_export(dirname(__DIR__) . '/index.php', true) . ';
			try { $t = new Tachyon\Util\File\Temporary("x"); echo $t->putContents("data") ? dirname($t) : "failed"; }
			catch (RuntimeException $e) { echo "refused"; }'));
}
mkdir("{$base}/fresh");
check("{$base}/fresh/tachyon" === temporary("{$base}/fresh", "{$base}/data1"), 'fresh temp dir not used');

// Made by someone else and open to all: the data folder instead
mkdir("{$base}/shared/tachyon", 0777, true);
chmod("{$base}/shared/tachyon", 0777);
check("{$base}/data2/_data_/_default_/tmp" === temporary("{$base}/shared", "{$base}/data2"),
	'world-writable temp dir used, or the data folder not');

// Neither private
mkdir("{$base}/data3/_data_/_default_/tmp", 0777, true);
chmod("{$base}/data3/_data_/_default_/tmp", 0777);
check('refused' === temporary("{$base}/shared", "{$base}/data3"), 'world-writable tmp folders used');

echo "ok\n";
