<?php

// Run with: php test/gpg-arguments.php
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

$dir = sys_get_temp_dir().'/gpg-arguments-test-'.getmypid();
mkdir("{$dir}/home", 0700, true);
register_shutdown_function(static function () use ($dir) {
	foreach (['gpg', 'argv'] as $f) {
		is_file("{$dir}/{$f}") && unlink("{$dir}/{$f}");
	}
	rmdir("{$dir}/home");
	rmdir($dir);
});

// A stand-in for gpg that writes its arguments, one per line, and lists no keys
file_put_contents("{$dir}/gpg", "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > '{$dir}/argv'\n");
chmod("{$dir}/gpg", 0700);

class RecordingPGP extends \Tachyon\Util\GPG\PGP
{
	public function __construct(string $homedir, string $binary)
	{
		$this->options['homedir'] = $homedir;
		$this->binary = $binary;
		$this->version = '2.4.7';
	}

	protected function _debug(string $msg) : void
	{
	}
}

$gpg = new RecordingPGP("{$dir}/home", "{$dir}/gpg");
$argv = static function () use ($dir) : array {
	return file("{$dir}/argv", FILE_IGNORE_NEW_LINES);
};

// A pattern is never read as an option
$attack = '--attribute-file=/tmp/x.php';
$gpg->keyInfo($attack);
$args = $argv();
$end = array_search('--', $args, true);
check(false !== $end, 'keyInfo() ends the options before the pattern');
check(array_search($attack, $args, true) > $end, 'keyInfo() passes the pattern after "--"');

$gpg->keyInfo($attack, true);
$args = $argv();
check(array_search($attack, $args, true) > array_search('--', $args, true), 'the secret key listing too');

// Key generation: the user ID comes from the name and address in the browser
$gpg->generateKey($attack, new \Tachyon\Util\SensitiveString(''));
$args = $argv();
$end = array_search('--', $args, true);
$uid = key(preg_grep('/^'.preg_quote($attack, '/').'/', $args));
check(false !== $end && null !== $uid && $uid > $end, 'generateKey() passes the user ID after "--"');

// Export and delete only take key IDs or fingerprints
foreach (['export' => fn($id) => $gpg->export($id), 'deleteKey' => fn($id) => $gpg->deleteKey($id, false)] as $name => $call) {
	@unlink("{$dir}/argv");
	try {
		$call($attack);
		check(false, "{$name}() refuses an option as key ID");
	} catch (\InvalidArgumentException $e) {
	}
	check(!is_file("{$dir}/argv"), "{$name}() runs nothing for an invalid key ID");
	try {
		$call('0xDEADBEEFDEADBEEF');
	} catch (\InvalidArgumentException $e) {
		check(false, "{$name}() takes a hex key ID");
	} catch (\Exception $e) {
		// key not found: the stand-in lists none
	}
	check(is_file("{$dir}/argv"), "{$name}() looks a hex key ID up");
}

// The browser's key ID becomes part of the backup file name
check(false === \Tachyon\Util\PGP\Backup::PGPKey('-----BEGIN PGP PUBLIC KEY BLOCK-----', '../../x'),
	'Backup::PGPKey() refuses a key ID that is not hex');

echo "gpg-arguments: OK\n";
