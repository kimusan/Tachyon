<?php

// Run with: php test/smime-signer-trust.php
// A valid S/MIME signature was shown as verified whoever made the
// certificate, so a self-signed certificate claiming the From address passed.
// verify() now also says what vouches for the certificate (a CA, or the
// user's own store) and whom it is issued to; the client shows the signature
// as verified only when that is the From address.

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

$dir = sys_get_temp_dir() . '/smime-trust-' . bin2hex(random_bytes(4));
mkdir("{$dir}/.smime", 0700, true);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dir)));

file_put_contents("{$dir}/x509.cnf", "[req]\ndistinguished_name=dn\n[dn]\n"
	. "[ca]\nbasicConstraints=critical,CA:true\nkeyUsage=critical,keyCertSign\nsubjectKeyIdentifier=hash\n"
	. "[leaf]\nbasicConstraints=CA:false\nkeyUsage=digitalSignature\nextendedKeyUsage=emailProtection\n"
	. "subjectAltName=email:alice@example.com\n");
function certificate(string $ext, string $cn, $issuer = null, $issuerKey = null): array
{
	global $dir;
	$key = openssl_pkey_new(['private_key_bits' => 2048]);
	$options = ['config' => "{$dir}/x509.cnf", 'x509_extensions' => $ext, 'digest_alg' => 'sha256'];
	$dn = ['commonName' => $cn] + ('leaf' === $ext ? ['emailAddress' => 'alice@example.com'] : []);
	$csr = openssl_csr_new($dn, $key, $options);
	openssl_x509_export(openssl_csr_sign($csr, $issuer, $issuerKey ?? $key, 1, $options, random_int(1, PHP_INT_MAX)), $pem);
	return [$pem, $key];
}
function signed(array $signer): string
{
	global $dir;
	file_put_contents("{$dir}/in", "Content-Type: text/plain\r\n\r\nPay the invoice.\r\n");
	openssl_pkcs7_sign("{$dir}/in", "{$dir}/out", $signer[0], $signer[1], [], PKCS7_DETACHED);
	return file_get_contents("{$dir}/out");
}

[$caPem, $caKey] = certificate('ca', 'Test CA');
file_put_contents("{$dir}/ca.pem", $caPem);
$alice = certificate('leaf', 'Alice', $caPem, $caKey);
// Anyone can make a certificate for alice@example.com
$forged = certificate('leaf', 'Alice');

$smime = new OpenSSL("{$dir}/.smime");
$smime->setCaInfo(["{$dir}/ca.pem", '']);

$r = $smime->verify(signed($alice));
check(true === $r['success'] && 'ca' === ($r['trust'] ?? null), 'CA-issued signer not trusted');
check(['alice@example.com'] === ($r['signers'] ?? null), 'signer address: ' . json_encode($r['signers'] ?? null));

$r = $smime->verify(signed($forged));
check(true === $r['success'], 'valid signature refused');
check('' === ($r['trust'] ?? null), 'self-signed signer trusted');
check(['alice@example.com'] === ($r['signers'] ?? null), 'forged signer address not shown');

// Unless the user has that certificate in their store
check($smime->storeCertificate($forged[0]), 'not imported');
check('store' === $smime->verify(signed($forged))['trust'], 'stored certificate not trusted');

// Altered content
$r = $smime->verify(str_replace('Pay the invoice.', 'Pay me instead.', signed($alice)));
check(false === $r['success'] && '' === $r['trust'], 'altered content verified');

echo "ok\n";
