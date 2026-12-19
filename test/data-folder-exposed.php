<?php

// Run with: php test/data-folder-exposed.php
// The admin panel's warning about a data folder the web server serves was
// switched off, because it fetched ./data/VERSION from the browser and every
// correctly refused request made Apache log "client denied", which fail2ban's
// apache-auth jail bans (RainLoop #1924). The server now decides: the folder
// counts as exposed when it lies inside DOCUMENT_ROOT and the web server has
// not set TACHYON_DATA_DENIED, which the shipped .htaccess does when Apache
// reads it.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$data = realpath(APP_DATA_FOLDER_PATH);
check(false !== $data, 'no data folder at ' . APP_DATA_FOLDER_PATH);
// A folder elsewhere, standing in for index.php's folder in a layout that
// keeps the data folder apart from it (Docker, the packages, Nextcloud)
$sibling = sys_get_temp_dir() . '/' . basename($data) . '-sibling';
@mkdir($sibling);
$exposed = function (array $server, ?string $index = null) use ($sibling): bool {
	unset($_SERVER['DOCUMENT_ROOT'], $_SERVER['TACHYON_DATA_DENIED'], $_SERVER['REDIRECT_TACHYON_DATA_DENIED']);
	$_SERVER = $server + $_SERVER;
	return \Tachyon\Utils::DataFolderExposed($index ?? $sibling);
};

// Inside the document root, nothing refuses it: nginx, Caddy, Apache with
// AllowOverride None
check($exposed(['DOCUMENT_ROOT' => dirname($data)]), 'data folder in the document root not reported');
check($exposed(['DOCUMENT_ROOT' => dirname($data) . '/']), 'trailing slash on the document root');
check($exposed(['DOCUMENT_ROOT' => $data]), 'data folder as the document root itself');

// Apache read the .htaccess files, before or after the rewrite to index.php,
// or another server says it has its own deny rule
check(!$exposed(['DOCUMENT_ROOT' => dirname($data), 'TACHYON_DATA_DENIED' => '1']), 'marker ignored');
check(!$exposed(['DOCUMENT_ROOT' => dirname($data), 'REDIRECT_TACHYON_DATA_DENIED' => '1']), 'marker after a rewrite ignored');

// Beside index.php but outside the document root: an alias such as
// /webmail -> /usr/share/tachyon, or a ~user/public_html userdir
check($exposed(['DOCUMENT_ROOT' => $sibling], dirname($data)), 'data folder beside index.php not reported');
check($exposed([], dirname($data)), 'data folder beside index.php without a document root not reported');
check(!$exposed(['DOCUMENT_ROOT' => $sibling, 'TACHYON_DATA_DENIED' => '1'], dirname($data)),
	'marker ignored beside index.php');
check(!$exposed([], $data . '-x'), 'an index.php folder that only shares the prefix');

// Outside the document root, or no document root to compare with (CLI)
check(!$exposed(['DOCUMENT_ROOT' => $sibling]), 'folder outside the document root reported');
check(!$exposed(['DOCUMENT_ROOT' => $data . '-x']), 'a document root that only shares the prefix');
check(!$exposed([]), 'no DOCUMENT_ROOT');
check(!$exposed(['DOCUMENT_ROOT' => '/nonexistent/' . uniqid()]), 'a document root that does not exist');
rmdir($sibling);

// The shipped .htaccess sets the marker, and only where mod_env exists
$htaccess = file_get_contents(__DIR__ . '/../.htaccess');
check((bool) preg_match('/<IfModule mod_env\.c>\s*SetEnv TACHYON_DATA_DENIED 1\s*<\/IfModule>/', $htaccess),
	'.htaccess does not set TACHYON_DATA_DENIED inside <IfModule mod_env.c>');

echo "ok\n";
