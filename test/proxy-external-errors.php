<?php

// Run with: php test/proxy-external-errors.php
// ?/ProxyExternal fetches a URL the user chose. A host it may not reach, or
// that refused the connection, used to end in a 500, where an open port gave
// a 404 with X-Content-Error: an oracle for which ports of a host are open.
// Every failure now answers the same 404.

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$sData = sys_get_temp_dir() . '/proxy-external-' . bin2hex(random_bytes(6));
mkdir($sData);
register_shutdown_function(static function () use ($sData) {
	exec('rm -rf ' . escapeshellarg($sData));
});
define('APP_DATA_FOLDER_PATH', $sData . '/');
$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../tachyon/v/0.0.0/include.php';

\Tachyon\Api::Actions();
// Tachyon's logger catches uncaught exceptions and the script then ends
// with status 0, so a failed check would pass: back to PHP's own handler
\restore_exception_handler();

// A logged in user, without a mail server behind it
$oActions = new class extends \Tachyon\Actions {
	public function getAccountFromToken(bool $bThrowExceptionOnFalse = true): ?\Tachyon\Model\Account
	{
		return (new \ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
	}
};
$oActions->Config()->Set('labs', 'use_local_proxy_for_external_images', true);
$oService = new \Tachyon\ServiceActions(new \MailSo\Base\Http, $oActions);

foreach ([
	'http://127.0.0.1:9/',          // loopback, refused before connecting
	'http://169.254.169.254/latest/', // cloud metadata
	'http://[::1]:22/',
	'http://localhost:6379/',
] as $sUrl) {
	http_response_code(200);
	try {
		$sResult = @$oService->SetPaths(['ProxyExternal', \MailSo\Base\Utils::UrlSafeBase64Encode($sUrl)])
			->ServiceProxyExternal();
	} catch (\Throwable $e) {
		throw new RuntimeException("{$sUrl}: threw " . get_class($e) . ': ' . $e->getMessage());
	}
	check('' === $sResult, "{$sUrl}: answered a body");
	check(404 === http_response_code(), "{$sUrl}: answered " . http_response_code() . ', not 404');
}

echo "proxy-external-errors: ok\n";
