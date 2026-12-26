<?php

// Run with: php test/login-sign-me-unused.php
// login.sign_me_auto = Unused is documented as "cannot be used", but only hid
// the checkbox: a login that posted signMe=1 still got the 30-day remember-me
// cookie, which also turned the idle AutoLogout off.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Tachyon's exception handler ends with status 0, so fail explicitly
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "login-sign-me-unused: {$message}\n");
		exit(1);
	}
}

\Tachyon\Api::Actions();

// A login that succeeds without a mail server, and notes the remember-me cookie
$oActions = new class extends \Tachyon\Actions {
	public bool $bSignMe = false;
	public function LoginProcess(string $sEmail, \Tachyon\Util\SensitiveString $oPassword, bool $bMainAccount = true): \Tachyon\Model\Account
	{
		return new \Tachyon\Model\MainAccount;
	}
	public function SetSignMeToken(\Tachyon\Model\MainAccount $oAccount): void
	{
		$this->bSignMe = true;
	}
};
$login = function (string $sSignMeAuto) use ($oActions) : bool {
	\Tachyon\Api::Config()->Set('login', 'sign_me_auto', $sSignMeAuto);
	$oActions->bSignMe = false;
	(new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams'))
		->setValue($oActions, ['Email' => 'user@example.com', 'Password' => 'secret', 'signMe' => 1]);
	try {
		$oActions->DoLogin();
	} catch (\Throwable $e) {
		// After the cookie: the AppData of a fake account
	}
	return $oActions->bSignMe;
};

check($login('DefaultOff'), 'signMe=1 gives no remember-me cookie at all');
check(!$login('Unused'), 'signMe=1 gives a remember-me cookie although sign_me_auto is Unused');

echo "login-sign-me-unused: ok\n";
