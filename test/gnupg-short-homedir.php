<?php

// Run with: php test/gnupg-short-homedir.php (as root, to hand a directory to another user)
namespace Tachyon\Util {
	class Log
	{
		public static array $warnings = [];
		public static function warning(string $name, string $msg) : void
		{
			static::$warnings[] = $msg;
		}
	}
}

namespace {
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

use Tachyon\Util\PGP\GnuPG;

$base = sys_get_temp_dir().'/gnupg-short-homedir-'.getmypid();
mkdir($base);
register_shutdown_function(static function () use ($base) {
	exec('rm -rf '.escapeshellarg($base));
});
$home = "{$base}/storage/example.com/user/.gnupg";
mkdir($home, 0700, true);
$other = "{$base}/attacker";
mkdir($other, 0777);

// Made by us: a private directory with a link to the homedir
$tmp = "{$base}/tmp-ours";
$link = GnuPG::shortHomedir($home, $tmp);
check($link === "{$tmp}/".md5($home) && readlink($link) === $home, 'a link in our own directory');
check(0700 === (fileperms($tmp) & 0777), 'the directory is private');
check($link === GnuPG::shortHomedir($home, $tmp), 'the link is used again');

// A link planted in our directory that points elsewhere is replaced
unlink($link);
symlink($other, $link);
check($link === GnuPG::shortHomedir($home, $tmp) && readlink($link) === $home, 'a wrong link is replaced');

// A directory someone else made (shared /tmp): not used at all
$tmp = "{$base}/tmp-theirs";
mkdir($tmp, 0777);
chmod($tmp, 0777);
symlink($other, "{$tmp}/".md5($home));
check(null === GnuPG::shortHomedir($home, $tmp), 'a world-writable directory is refused');
if (0 === posix_geteuid()) {
	chmod($tmp, 0700);
	chown($tmp, 12345);
	check(null === GnuPG::shortHomedir($home, $tmp), "another user's directory is refused");
}

// Without posix, run by a user who does not own the code (#249 review)
if (0 === posix_geteuid()) {
	$tmp = "{$base}/nobody/tmp";
	mkdir(dirname($tmp));
	chown(dirname($tmp), 'nobody');
	// The code stays root's, readable by nobody
	copy(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/tachyon_util/pgp/gnupg.php', "{$base}/gnupg.php");
	copy(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/tachyon_util/file/temporary.php', "{$base}/temporary.php");
	$child = "{$base}/child.php";
	file_put_contents($child, '<?php
namespace Tachyon\\Util { class Log { public static function warning($n, $m) {} } }
namespace { require '.var_export("{$base}/temporary.php", true).'; require '.var_export("{$base}/gnupg.php", true).';
echo \\Tachyon\\Util\\PGP\\GnuPG::shortHomedir('.var_export($home, true).', '.var_export($tmp, true).') ?? "null"; }');
	$out = shell_exec('runuser -u nobody -- php -n '.escapeshellarg($child).' 2>&1');
	check("{$tmp}/".md5($home) === $out, "without posix, our own directory is used: {$out}");
}

// The directory itself a link
$tmp = "{$base}/tmp-link";
symlink($other, $tmp);
check(null === GnuPG::shortHomedir($home, $tmp), 'a linked directory is refused');

echo "gnupg-short-homedir: OK\n";
}
