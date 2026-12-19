<?php

// Run with: php test/admin-password-file.php
// The generated admin password was written to admin_password.txt in the data
// folder. Where the web server serves that folder, the file was a fixed URL,
// and anyone could make it appear by opening the admin panel. There it now
// gets a random name; the weak password notice and the clean-up after a
// password change find it under either name.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

is_dir(APP_PRIVATE_DATA) || mkdir(APP_PRIVATE_DATA, 0700, true);
$data = realpath(APP_DATA_FOLDER_PATH);
unset($_SERVER['TACHYON_DATA_DENIED'], $_SERVER['REDIRECT_TACHYON_DATA_DENIED']);

// Data folder inside the document root: a random name, new every time, even
// where the server says it refuses requests (the name is the second layer)
foreach ([[], ['TACHYON_DATA_DENIED' => '1']] as $extra) {
	$_SERVER = ['DOCUMENT_ROOT' => dirname($data)] + $extra + $_SERVER;
	$a = \Tachyon\Utils::AdminPasswordFile();
	$b = \Tachyon\Utils::AdminPasswordFile();
	check(dirname($a) . '/' === rtrim(APP_PRIVATE_DATA, '/') . '/', "not in the data folder: {$a}");
	check((bool) preg_match('/^admin_password-[0-9a-f]{32}\.txt$/D', basename($a)), "not a random name: {$a}");
	check($a !== $b, 'the same name twice');
	unset($_SERVER['TACHYON_DATA_DENIED']);
}

// Outside the document root and away from index.php, or no document root
// (CLI, Docker's entrypoint request goes to a document root without the data
// folder): the documented name
$elsewhere = sys_get_temp_dir() . '/docroot-' . uniqid();
mkdir($elsewhere);
foreach ([$elsewhere, null] as $root) {
	unset($_SERVER['DOCUMENT_ROOT']);
	null === $root || $_SERVER['DOCUMENT_ROOT'] = $root;
	check(APP_PRIVATE_DATA . 'admin_password.txt' === \Tachyon\Utils::AdminPasswordFile($elsewhere),
		'document root ' . var_export($root, true) . ' did not give admin_password.txt');
}
// Beside index.php but outside the document root (an alias or a userdir): served
$_SERVER['DOCUMENT_ROOT'] = $elsewhere;
check((bool) preg_match('/^admin_password-[0-9a-f]{32}\.txt$/D', basename(\Tachyon\Utils::AdminPasswordFile(dirname($data)))),
	'data folder beside index.php did not get a random name');
rmdir($elsewhere);

// Both names are found, nothing else is
$random = 'admin_password-' . str_repeat('0123456789abcdef', 2) . '.txt';
$decoys = ['admin_password.txt.bak', 'admin_password-x.txt', 'admin_password-' . str_repeat('a', 31) . '.txt',
	'admin_password-' . str_repeat('A', 32) . '.txt', 'old_admin_password.txt'];
foreach (array_merge(['admin_password.txt', $random], $decoys) as $name) {
	file_put_contents(APP_PRIVATE_DATA . $name, "secret\n");
}
$found = array_map('basename', \Tachyon\Utils::AdminPasswordFiles());
sort($found);
check(['admin_password-0123456789abcdef0123456789abcdef.txt', 'admin_password.txt'] === $found,
	'found: ' . implode(', ', $found));
foreach (array_merge(['admin_password.txt', $random], $decoys) as $name) {
	unlink(APP_PRIVATE_DATA . $name);
}
check([] === \Tachyon\Utils::AdminPasswordFiles(), 'files left over');

echo "ok\n";
