<?php

// Run with: php test/plugin-json-session.php
// Core checked the session of its own JSON actions only; plugin actions ran for
// anyone holding the login page's CSRF token, and each plugin had to check for
// itself (deepl-translate didn't, with "users may use their own key" off).
// Plugin actions now need a user session, or an admin session through the
// admin panel, unless the plugin declared them public.
define('APP_VERSION', 'test');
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

// Stand-ins for the session checks: they throw like the real ones do
trait FakeSession
{
	public bool $loggedIn = false;
	public bool $adminLoggedIn = false;
	public function getAccountFromToken(bool $bThrowExceptionOnFalse = true) : ?\Tachyon\Model\Account
	{
		if (!$this->loggedIn) {
			throw new \Tachyon\Exceptions\ClientException(\Tachyon\Notifications::AuthError);
		}
		return (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
	}
	public function IsAdminLoggined(bool $bThrowExceptionOnFalse = true) : bool
	{
		if (!$this->adminLoggedIn) {
			throw new \Tachyon\Exceptions\ClientException(\Tachyon\Notifications::AuthError);
		}
		return true;
	}
}
class UserActions extends \Tachyon\Actions { use FakeSession; }
class AdminActions extends \Tachyon\ActionsAdmin { use FakeSession; }

function manager(\Tachyon\Actions $actions) : \Tachyon\Plugins\Manager
{
	$manager = (new ReflectionClass(\Tachyon\Plugins\Manager::class))->newInstanceWithoutConstructor();
	(new ReflectionProperty(\Tachyon\Plugins\Manager::class, 'oActions'))->setValue($manager, $actions);
	(new ReflectionProperty(\Tachyon\Plugins\Manager::class, 'bIsEnabled'))->setValue($manager, true);
	return $manager;
}

function runs(\Tachyon\Plugins\Manager $manager, string $action) : bool
{
	try {
		// What ServiceActions does before the plugin's before-hook
		$manager->RequireJsonSession("DoPlugin{$action}");
		return 'ran' === $manager->RunAdditionalJson("DoPlugin{$action}");
	} catch (\Tachyon\Exceptions\ClientException $e) {
		check(\Tachyon\Notifications::AuthError === $e->getCode(), 'refused with code '.$e->getCode());
		return false;
	}
}

$ran = static fn() => 'ran';

$user = (new ReflectionClass(UserActions::class))->newInstanceWithoutConstructor();
$m = manager($user);
$m->AddAdditionalJsonAction('DeeplTranslate', $ran);
$m->AddAdditionalJsonAction('LoginExampleAuthUrl', $ran, true);
$m->AddAdditionalJsonAction('LoginGMailAuthUrl', $ran);
$m->AddAdditionalJsonAction('LoginO365AuthUrl', $ran);
$m->AddAdditionalJsonAction('LoginOAuth2AuthUrl', $ran);
$m->AddAdditionalJsonAction('LoginGMailClaim', $ran);

check(!runs($m, 'DeeplTranslate'), 'a plugin action ran without a session');
check(!runs($m, 'LoginGMailClaim'), 'the OAuth2 claim ran without a session');
check(runs($m, 'LoginExampleAuthUrl'), 'a public action was refused without a session');
foreach (['LoginGMailAuthUrl', 'LoginO365AuthUrl', 'LoginOAuth2AuthUrl'] as $action) {
	check(runs($m, $action), "{$action} (login button) was refused without a session");
}
$user->adminLoggedIn = true;
check(!runs($m, 'DeeplTranslate'), 'an admin session let a user action run');
$user->loggedIn = true;
check(runs($m, 'DeeplTranslate'), 'a plugin action was refused with a session');
check(runs($m, 'LoginGMailClaim'), 'the OAuth2 claim was refused with a session');

$admin = (new ReflectionClass(AdminActions::class))->newInstanceWithoutConstructor();
$m = manager($admin);
$m->AddAdditionalJsonAction('JsonAdminRestoreData', $ran);
$m->AddAdditionalJsonAction('DeeplTranslate', $ran);
check(!runs($m, 'JsonAdminRestoreData'), 'an admin panel plugin action ran without an admin session');
$admin->loggedIn = true;
check(!runs($m, 'DeeplTranslate'), 'a user session was enough through the admin panel');
$admin->adminLoggedIn = true;
check(runs($m, 'JsonAdminRestoreData'), 'an admin panel plugin action was refused with an admin session');

// The registration a plugin uses passes the flag on
$src = file_get_contents(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/Tachyon/Plugins/AbstractPlugin.php');
check((bool) preg_match('/function addJsonHook\([^)]*bool \$bPublic = false\)/', $src)
	&& str_contains($src, 'AddAdditionalJsonAction($sActionName, array($this, $sFunctionName ?: $sActionName), $bPublic)'),
	'addJsonHook() does not take or pass the public flag');
$src = file_get_contents(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/Tachyon/ServiceActions.php');
check((bool) preg_match('/HasAdditionalJson\(\$sMethodName\)\) \{\s*\$this->Plugins\(\)->RequireJsonSession\(\$sMethodName\);\s*\$this->Plugins\(\)->RunHook\("json\.before-/', $src),
	'ServiceActions does not check the session before the before-hook');

echo "ok\n";
