<?php

// Run with: php test/login-fault-delay.php
// Only the login form waited after a failed login (login.fault_delay), in
// DoLogin. Everything else that calls LoginProcess() answered at once:
// login-external, login-http, login-remote, login-cpanel, proxy-auth, the SSO
// login and adding an additional account, so passwords could be tried through
// them at full speed. LoginProcess() now waits itself.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';
require __DIR__ . '/../plugins/login-external/index.php';

// Tachyon's exception handler ends with status 0, so fail explicitly
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "login-fault-delay: {$message}\n");
		exit(1);
	}
}

$oActions = \Tachyon\Api::Actions();
\Tachyon\Api::Config()->Set('login', 'fault_delay', 1);

// Seconds until $login returns or throws, in a request that starts now
$time = static function (callable $login) : float {
	$start = $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
	ob_start();
	try {
		$login();
	} catch (\Throwable $e) {
	} finally {
		ob_end_clean();
	}
	return microtime(true) - $start;
};
$empty = new \Tachyon\Util\SensitiveString('');

check($time(fn() => $oActions->LoginProcess('user@example.com', $empty)) >= 0.9,
	'a failed login is answered at once');
check($time(fn() => $oActions->LoginProcess('user@example.com', $empty, false)) >= 0.9,
	'a failed additional account login is answered at once');

// A plugin that calls LoginProcess() gets the delay without doing anything
$_POST = ['Email' => 'user@example.com', 'Password' => '', 'Output' => 'json'];
check($time(fn() => (new LoginExternalPlugin())->ServiceExternalLogin()) >= 0.9,
	'login-external: a failed login is answered at once');

// The wait counts from the start of the request, not from the failure
check($time(function () use ($oActions, $empty) {
	$_SERVER['REQUEST_TIME_FLOAT'] -= 5;
	$oActions->LoginProcess('user@example.com', $empty);
}) < 0.5, 'a request older than the delay still waits');

\Tachyon\Api::Config()->Set('login', 'fault_delay', 0);
check($time(fn() => $oActions->LoginProcess('user@example.com', $empty)) < 0.5,
	'fault_delay = 0 still waits');

echo "login-fault-delay: ok\n";
