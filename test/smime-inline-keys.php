<?php

// Run with: php test/smime-inline-keys.php
// openssl reads a key or certificate given as "file://path" from disk.
// SMimeExportPrivateKey passed the client's privateKey through, so a logged-in
// user could export any PEM key the web server can read, such as its TLS key.
// Keys and certificates are now taken inline only.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

use Tachyon\Util\SMime\OpenSSL;
use Tachyon\Util\SMime\Certificate;
use Tachyon\Util\SensitiveString;

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

function refused(callable $fn): bool
{
	try {
		$fn();
	} catch (\RuntimeException $e) {
		return str_contains($e->getMessage(), 'file://');
	}
	return false;
}

$dir = sys_get_temp_dir() . '/smime-inline-' . bin2hex(random_bytes(4));
mkdir("{$dir}/.smime", 0700, true);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dir)));

// A key and certificate the web server can read, such as its TLS key
$cert = new Certificate;
$cert->distinguishedName['commonName'] = 'Server';
$cert->distinguishedName['emailAddress'] = 'server@example.com';
$pair = $cert->createSelfSigned(new SensitiveString(''));
openssl_pkey_export(openssl_pkey_get_private($pair['pkey'], ''), $serverKey);
file_put_contents("{$dir}/server.key", $serverKey);
file_put_contents("{$dir}/server.crt", $pair['x509']);
$path = "file://{$dir}/server.key";

$smime = new OpenSSL("{$dir}/.smime");
// What SMimeExportPrivateKey does with privateKey=file://...
check(refused(fn() => $smime->setPrivateKey($path, new SensitiveString(''))), 'file:// key loaded');
check(refused(fn() => $smime->setCertificate("file://{$dir}/server.crt")), 'file:// certificate loaded');
check(refused(fn() => $smime->encrypt("text\r\n", ["file://{$dir}/server.crt"])), 'file:// encryption certificate');

// Inline keys work as before
$smime->setPrivateKey($pair['pkey'], new SensitiveString(''));
check(str_contains($smime->exportPrivateKey(new SensitiveString('')), 'PRIVATE KEY-----'), 'inline key not exported');
check(!refused(fn() => $smime->storeCertificate($pair['x509'])), 'inline certificate not imported');

// A file:// stored earlier is not followed when the store is listed
file_put_contents("{$dir}/.smime/old.crt", "file://{$dir}/server.crt");
check(1 === count($smime->certificates(true)), 'stored file:// read');

echo "ok\n";
