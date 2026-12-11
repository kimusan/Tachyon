<?php

// Run with: php test/bimi-empty-logo.php
// A BIMI record with an empty l= (the standard "no logo" form) did not match
// the pattern, so the whole TXT record came back as the logo URL and the
// avatars plugin tried to fetch it. (SnappyMail b16fa3918)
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

$logo = static function (string $record) : string {
	if (method_exists(\Tachyon\Util\DNS::class, 'bimiLogo')) {
		return \Tachyon\Util\DNS::bimiLogo($record);
	}
	// Before: inline in DNS::BIMI()
	return preg_replace('/^.+l=([^;]+)(;.*)?$/D', '$1', $record);
};

check('https://example.com/logo.svg' === $logo('v=BIMI1; l=https://example.com/logo.svg; a=https://example.com/vmc.pem'), 'the logo is not read');
check('https://example.com/logo.svg' === $logo('v=BIMI1; l=https://example.com/logo.svg'), 'a record ending with l= is not read');
check('' === $logo('v=BIMI1; l=; a=;'), 'an empty l= gives '.json_encode($logo('v=BIMI1; l=; a=;')));
check('' === $logo('v=BIMI1; l='), 'an empty l= at the end gives '.json_encode($logo('v=BIMI1; l=')));
check('' === $logo('v=BIMI1; a=https://example.com/vmc.pem'), 'a record without l= gives '.json_encode($logo('v=BIMI1; a=https://example.com/vmc.pem')));

echo "bimi-empty-logo: ok\n";
