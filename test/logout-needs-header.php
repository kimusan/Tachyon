<?php

// Run with: php test/logout-needs-header.php
// Logout was the one JSON action that skipped the CSRF check, bare GET included,
// so any same-origin request the browser makes for a message (an image shown
// with the image proxy off, a style sheet) could log the reader out. It still
// skips the token comparison but needs the X-SM-Token header, which the client
// always sends and a message cannot add.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Tachyon's exception handler ends with status 0, so fail explicitly
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "logout-needs-header: {$message}\n");
		exit(1);
	}
}

$logout = function (array $server) : array {
	$_SERVER = $server + ['REQUEST_METHOD' => 'GET', 'REQUEST_TIME_FLOAT' => microtime(true)];
	$_POST = [];
	$oService = new \Tachyon\ServiceActions(\MailSo\Base\Http::SingletonInstance(), \Tachyon\Api::Actions());
	$oService->SetPaths(['', 'Json', 'Logout']);
	ob_start();
	$sJson = $oService->ServiceJson();
	ob_end_clean();
	return json_decode($sJson, true);
};

$aBare = $logout([]);
check(\Tachyon\Notifications::InvalidToken === ($aBare['code'] ?? null), 'a bare GET logs out');

$aClient = $logout(['HTTP_X_SM_TOKEN' => 'stale']);
check(!isset($aClient['code']), 'a logout with a stale token in the header is refused');

echo "logout-needs-header: ok\n";
