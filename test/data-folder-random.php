<?php

// Run with: php test/data-folder-random.php
// The zip and tar releases kept their data in data/, a fixed path in the
// document root that web servers ignoring .htaccess serve to anyone. A new
// install now gets data-<32 hex digits>/; an existing data/ keeps working.

require __DIR__ . '/../tachyon/v/0.0.0/datapath.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

// An install root as the release unpacks it: index.php and data/ holding
// only .htaccess, README.md and VERSION
function root(): string
{
	$root = sys_get_temp_dir() . '/tachyon-root-' . bin2hex(random_bytes(4)) . '/';
	mkdir($root . 'data', 0755, true);
	foreach (['index.php', 'data/.htaccess', 'data/README.md', 'data/VERSION'] as $file) {
		file_put_contents($root . $file, 'x');
	}
	return $root;
}

function cleanup(string $dir): void
{
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
		$entry->isDir() ? rmdir($entry) : unlink($entry);
	}
	rmdir($dir);
}

$randoms = fn(string $root) => array_values(preg_grep('/^data-[0-9a-f]{32}$/D', scandir($root)));

// New install: a random folder, private, and the same one next time
$root = root();
$folder = tachyon_data_folder($root);
check((bool) preg_match('#^' . preg_quote($root, '#') . 'data-[0-9a-f]{32}/$#D', $folder), "not a random folder: {$folder}");
check(is_dir($folder), 'folder not created');
check(0700 === (fileperms($folder) & 0777), sprintf('mode %o', fileperms($folder) & 0777));
check($folder === tachyon_data_folder($root), 'a second folder');
check(1 === count($randoms($root)), 'more than one folder');

// Other names next to it are not data folders
mkdir($root . 'data-backup');
mkdir($root . 'data-' . str_repeat('A', 32));
check($folder === tachyon_data_folder($root), 'picked up another folder');
cleanup($root);

// An existing install in data/ keeps it, whichever way it shows
foreach (['INSTALLED', 'SALT.php', '_data_/'] as $mark) {
	$root = root();
	'/' === substr($mark, -1) ? mkdir($root . 'data/' . $mark) : file_put_contents($root . 'data/' . $mark, 'x');
	check($root . 'data/' === tachyon_data_folder($root), "data/ with {$mark} not kept");
	check([] === $randoms($root), "a random folder beside data/ with {$mark}");
	cleanup($root);
}

// Requests that start a new install together end up in one folder: while
// one holds the lock and creates the folder, another waits, then finds it
// rather than creating its own
$root = root();
$lock = fopen($root . 'index.php', 'r');
flock($lock, LOCK_EX);
$code = 'require ' . var_export(__DIR__ . '/../tachyon/v/0.0.0/datapath.php', true) . ';'
	. ' echo tachyon_data_folder(' . var_export($root, true) . ');';
$proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes);
usleep(500000);
check(proc_get_status($proc)['running'], 'did not wait for the lock');
$mine = 'data-' . str_repeat('0', 32);
mkdir($root . $mine, 0700);
flock($lock, LOCK_UN);
$seen = stream_get_contents($pipes[1]);
proc_close($proc);
check($root . $mine . '/' === $seen, "created its own folder: {$seen}");
check([$mine] === $randoms($root), 'folders: ' . implode(', ', $randoms($root)));
cleanup($root);

// A root PHP may not write to stays with data/, as before (not checkable as
// root, who may write anywhere)
if (function_exists('posix_geteuid') && 0 !== posix_geteuid()) {
	$root = root();
	chmod($root, 0555);
	check($root . 'data/' === tachyon_data_folder($root), 'unwritable root did not stay with data/');
	chmod($root, 0755);
	cleanup($root);
}

echo "ok\n";
