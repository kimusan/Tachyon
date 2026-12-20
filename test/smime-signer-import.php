<?php

// Run with: php test/smime-signer-import.php
// Clicking Verify on an S/MIME signed mail added every certificate the
// signature carried to the user's store, verified or not, and Compose
// encrypts to every stored certificate of a recipient. A sender could so
// plant a certificate for someone else's address. Now only the signer's
// certificate is imported, and only when a CA vouches for it.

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

$dir = sys_get_temp_dir() . '/smime-import-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dir)));

file_put_contents("{$dir}/x509.cnf", "[req]\ndistinguished_name=dn\n[dn]\n"
	. "[ca]\nbasicConstraints=critical,CA:true\nkeyUsage=critical,keyCertSign\n"
	. "[leaf]\nbasicConstraints=CA:false\nkeyUsage=digitalSignature\nextendedKeyUsage=emailProtection\n");
function certificate(string $ext, string $email, $issuer = null, $issuerKey = null): array
{
	global $dir;
	$key = openssl_pkey_new(['private_key_bits' => 2048]);
	$options = ['config' => "{$dir}/x509.cnf", 'x509_extensions' => $ext, 'digest_alg' => 'sha256'];
	$csr = openssl_csr_new(['commonName' => $email, 'emailAddress' => $email], $key, $options);
	openssl_x509_export(openssl_csr_sign($csr, $issuer, $issuerKey ?? $key, 1, $options, random_int(1, PHP_INT_MAX)), $pem);
	return [$pem, $key];
}
// A detached signature that also carries a certificate for partner@example.com
function signed(array $signer, string $extra): string
{
	global $dir;
	file_put_contents("{$dir}/in", "Content-Type: text/plain\r\n\r\nHello.\r\n");
	file_put_contents("{$dir}/extra.pem", $extra);
	openssl_pkcs7_sign("{$dir}/in", "{$dir}/out", $signer[0], $signer[1], [], PKCS7_DETACHED, "{$dir}/extra.pem");
	return file_get_contents("{$dir}/out");
}

$oActions = \Tachyon\Api::Actions();
$smimeProperty = new ReflectionProperty($oActions, 'SMIME');
// What the client sends after clicking Verify, with the signature part too,
// as it used to for the import
function verify(string $mime, string $store): array
{
	global $oActions, $smimeProperty, $dir;
	mkdir($store, 0700, true);
	$smime = new OpenSSL($store);
	$smime->setCaInfo(["{$dir}/ca.pem"]);
	$smimeProperty->setValue($oActions, $smime);
	preg_match('/filename="?smime\.p7s"?\r?\n\r?\n(.+?)\r?\n\r?\n/s', $mime, $m);
	$oActions->SetActionParams(['bodyPart' => $mime, 'detached' => 1, 'sigPart' => $m[1] ?? '']);
	$oActions->DoSMimeVerifyMessage();
	return array_column($smime->certificates(true), 'emailAddress');
}

[$caPem, $caKey] = certificate('ca', 'ca@example.com');
file_put_contents("{$dir}/ca.pem", $caPem);
$planted = certificate('leaf', 'partner@example.com')[0];

// A signer nobody vouches for: nothing is imported
check([] === verify(signed(certificate('leaf', 'mallory@example.com'), $planted), "{$dir}/s1"),
	'certificates of an unvouched signer imported');

// A signer a CA vouches for: that certificate only
check(['alice@example.com'] === verify(signed(certificate('leaf', 'alice@example.com', $caPem, $caKey), $planted), "{$dir}/s2"),
	'not only the CA-issued signer imported');

// Altered content: nothing
$mime = str_replace("\nHello.", "\nGoodbye.", signed(certificate('leaf', 'alice@example.com', $caPem, $caKey), $planted));
check([] === verify($mime, "{$dir}/s3"), 'certificates of a failed signature imported');

echo "ok\n";
