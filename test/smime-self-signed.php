<?php

// Run with: php test/smime-self-signed.php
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

$libs = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
check(!is_file("{$libs}tachyon_util/smime/tachyon.key"), 'no CA private key in the code tree');

foreach (['new key' => null, 'given key' => true] as $case => $given) {
	$cert = new \Tachyon\Util\SMime\Certificate();
	$cert->distinguishedName['commonName'] = 'Alice';
	$cert->distinguishedName['emailAddress'] = 'alice@example.com';
	$key = null;
	if ($given) {
		openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
	}
	$result = $cert->createSelfSigned(new \Tachyon\Util\SensitiveString(''), $key);
	$info = openssl_x509_parse($result['x509']);
	check($info['subject'] === $info['issuer'], "{$case}: issued by itself");
	check(1 === openssl_x509_verify($result['x509'], openssl_pkey_get_public($result['x509'])), "{$case}: signed with its own key");
	check(str_contains($info['extensions']['basicConstraints'] ?? '', 'CA:FALSE'), "{$case}: not a CA");
	check(str_contains($info['extensions']['subjectAltName'] ?? '', 'alice@example.com'), "{$case}: carries the address");
	check(openssl_x509_check_private_key($result['x509'], openssl_pkey_get_private($result['pkey'], '')), "{$case}: the key belongs to it");
}

echo "smime-self-signed: OK\n";
