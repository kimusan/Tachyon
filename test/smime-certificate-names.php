<?php

// Run with: php test/smime-certificate-names.php
// Imported certificates were named after their subjectKeyIdentifier.
// openssl_x509_parse() returns that extension's raw bytes when they do not
// decode, so a certificate in a signed mail could name a path outside the
// user's store. They are now named after their sha256 fingerprint.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

use Tachyon\Util\SMime\OpenSSL;

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

$dir = sys_get_temp_dir() . '/smime-names-' . bin2hex(random_bytes(4));
mkdir("{$dir}/a/b/.smime", 0700, true);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dir)));

// A certificate whose subjectKeyIdentifier is the bytes "../../evil"
file_put_contents("{$dir}/ski.cnf", "[req]\ndistinguished_name=dn\n[dn]\n[ext]\n"
	. '2.5.29.14=DER:' . bin2hex('../../evil') . "\n");
$key = openssl_pkey_new(['private_key_bits' => 2048]);
$options = ['config' => "{$dir}/ski.cnf", 'x509_extensions' => 'ext', 'digest_alg' => 'sha256'];
$csr = openssl_csr_new(['commonName' => 'Evil', 'emailAddress' => 'evil@example.com'], $key, $options);
openssl_x509_export(openssl_csr_sign($csr, null, $key, 1, $options), $pem);
check('../../evil' === openssl_x509_parse($pem)['extensions']['subjectKeyIdentifier'], 'test certificate');
$id = openssl_x509_fingerprint($pem, 'sha256');

$smime = new OpenSSL("{$dir}/a/b/.smime");
check($smime->storeCertificate($pem), 'not imported');
check(!file_exists("{$dir}/a/evil.crt"), 'written outside the store');
check(is_file("{$dir}/a/b/.smime/{$id}.crt"), 'not named by fingerprint');
check([$id] === array_column($smime->certificates(true), 'id'), 'id is not the fingerprint');

// A file named the old way, or planted, is renamed inside the store
unlink("{$dir}/a/b/.smime/{$id}.crt");
file_put_contents("{$dir}/a/b/.smime/old.crt", $pem);
check([$id] === array_column($smime->certificates(true), 'id'), 'old file not listed by fingerprint');
check(!file_exists("{$dir}/a/evil.crt"), 'renamed outside the store');
check(is_file("{$dir}/a/b/.smime/{$id}.crt"), 'old file not renamed');

echo "ok\n";
