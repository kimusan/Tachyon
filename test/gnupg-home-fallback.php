<?php

// Run with: php test/gnupg-home-fallback.php
// For the ~/.gnupg fallback, without HOME the home directory came from
// "echo ~", which then answers a literal "~": the homedir became the relative
// path "~/.gnupg/...". (The rest of SnappyMail d9ab77611)
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

$home = static function () : string {
	if (method_exists(\Tachyon\Util\PGP\GnuPG::class, 'home')) {
		return \Tachyon\Util\PGP\GnuPG::home();
	}
	// Before: inline in Actions\Pgp::GnuPG()
	return (@$_SERVER['HOME'] ?: \exec('echo ~') ?: \dirname(\getcwd()));
};

if ('child' === ($argv[1] ?? '')) {
	echo $home();
	exit;
}

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

check(str_starts_with($home(), '/'), 'with HOME: '.$home());
$withoutHome = shell_exec('env -u HOME '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' child');
check(str_starts_with((string) $withoutHome, '/'), 'without HOME the home directory is '.json_encode($withoutHome));

echo "gnupg-home-fallback: ok\n";
