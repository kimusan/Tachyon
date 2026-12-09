<?php

// Run with: php test/nextcloud-session-user.php
// The Nextcloud and ownCloud apps reused whatever Tachyon session the browser
// had for whoever was logged in to Nextcloud now. A Nextcloud session that ran
// out, or a browser closed without logging out, left the previous user's
// mailbox (and with remember-me, for 30 days) to the next Nextcloud user on
// that browser. The apps now log out a session made for another user, the
// admin panel's included, and no longer set remember-me themselves.
//
// The helpers run against stand-ins for Nextcloud/ownCloud and Tachyon; each
// app runs in its own process, as both declare the same class.

namespace {
	if (!isset($argv[1])) {
		foreach (['nextcloud', 'owncloud'] as $app) {
			\passthru(\escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . \escapeshellarg(__FILE__) . ' ' . $app, $rc);
			if ($rc) {
				exit($rc);
			}
		}
		echo "ok\n";
		exit;
	}
	define('APP_SALT', 'salt-of-this-install');
	define('APP_PRIVATE_DATA', '/nonexistent/');

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			fwrite(STDERR, "{$GLOBALS['argv'][1]}: {$message}\n");
			exit(1);
		}
	}

	// What the stand-ins saw
	$GLOBALS['events'] = [];
	$GLOBALS['uid'] = '';
	$GLOBALS['admins'] = [];
	$GLOBALS['userValues'] = [];
	$GLOBALS['appConfig'] = ['sign_me_auto' => 'DefaultOn'];
}

namespace OCP {
	class Server
	{
		public static function get(string $c)
		{
			return match ($c) {
				IUserSession::class => new class { function getUser() { return \OC::user(); } },
				IGroupManager::class => new class { function isAdmin($uid) { return \in_array($uid, $GLOBALS['admins']); } },
				IConfig::class => \OC::$server->getConfig(),
				ISession::class => \OC::$server->getSession(),
				default => throw new \LogicException($c),
			};
		}
	}
	interface IUserSession {}
	interface IConfig {}
	interface IURLGenerator {}
	interface ISession {}
	interface IGroupManager {}
}
namespace OCP\App { interface IAppManager {} }
namespace OCP\AppFramework\Http { class Response {} }

namespace {
	class OC
	{
		public static $server;
		public static function user()
		{
			$uid = $GLOBALS['uid'];
			return $uid ? new class ($uid) { function __construct(private $u) {} function getUID() { return $this->u; } } : null;
		}
	}
	OC::$server = new class {
		function getUserSession() { return new class { function getUser() { return \OC::user(); } }; }
		function getConfig() { return new class {
			function getUserValue($uid, $app, $key, $default = '') { return $GLOBALS['userValues'][$uid][$key] ?? $default; }
			function getAppValue($app, $key, $default = '') { return $default; }
			function setUserValue(...$a) {}
		}; }
		function getSession()
		{
			return new class extends \ArrayObject {
				function offsetGet(mixed $k) : mixed { return $this->offsetExists($k) ? parent::offsetGet($k) : null; }
			};
		}
	};
	class OC_User
	{
		public static function isAdminUser($uid) { return \in_array($uid, $GLOBALS['admins']); }
	}
}

namespace Tachyon\Enumerations {
	enum SignMeType : string { case DefaultOff = 'DefaultOff'; case DefaultOn = 'DefaultOn'; }
}

namespace Tachyon\Util {
	class Cookies
	{
		public static array $jar = [];
		public static function get(string $n) : ?string { return self::$jar[$n] ?? null; }
		public static function set(string $n, string $v) : void { self::$jar[$n] = $v; }
		public static function clear(string $n) : void { unset(self::$jar[$n]); }
	}
	class Crypt
	{
		public static function DecryptUrlSafe($s, $salt) { return $s; }
	}
	class SensitiveString
	{
		public function __construct(public string $s) {}
		public function __toString() : string { return $this->s; }
	}
	class Log
	{
		public static function __callStatic($m, $a) {}
	}
}

namespace Tachyon {
	class Utils
	{
		public static function EncodeKeyValuesQ(array $a) : string { return \implode('|', $a); }
	}
	class Api
	{
		public static Actions $actions;
		public static function Actions() { return self::$actions; }
		public static function Config()
		{
			return new class {
				function Get($s, $k, $d = null) { return $GLOBALS['appConfig'][$k] ?? $d; }
			};
		}
	}
	// A Tachyon session: whose it is, as the cookies say
	class Actions
	{
		public ?string $session = null;
		public function getMainAccountFromToken(bool $b = true)
		{
			return $this->session;
		}
		public function DoLogout() : array
		{
			$GLOBALS['events'][] = 'logout ' . ($this->session ?? '-');
			$this->session = null;
			return [];
		}
		public function LoginProcess($email, $pass)
		{
			$GLOBALS['events'][] = "login {$email}";
			$this->session = $email;
			return $email;
		}
		public function SetSignMeToken($oAccount) : void
		{
			$GLOBALS['events'][] = 'remember-me';
		}
		public function IsAdminLoggined(bool $b = true) : bool
		{
			return isset(\Tachyon\Util\Cookies::$jar['smadmin']);
		}
		public function newAdminSession() : string
		{
			return 'admin-session';
		}
		public function Logger()
		{
			return new class { function AddSecret($s) {} };
		}
	}
}

namespace {
	use Tachyon\Util\Cookies;

	$app = $argv[1];
	// Loaded as written, except that Nextcloud's helper stops early under the
	// CLI (occ), which this test runs under too
	$src = \file_get_contents(dirname(__DIR__) . "/integrations/{$app}/tachyon/lib/Util/TachyonHelper.php");
	$src = \str_replace("\\php_sapi_name()", "'test'", $src, $n);
	check('owncloud' === $app || 1 === $n, 'Nextcloud\'s CLI check moved');
	eval('?>' . $src);
	$helper = \OCA\Tachyon\Util\TachyonHelper::class;
	\Tachyon\Api::$actions = $actions = new \Tachyon\Actions;
	$GLOBALS['userValues'] = [
		'alice' => ['tachyon-email' => 'alice@example.com', 'passphrase' => 'alice-pw', 'tachyon-password' => 'alice-pw'],
		'bob' => ['tachyon-email' => 'bob@example.com', 'passphrase' => 'bob-pw', 'tachyon-password' => 'bob-pw'],
	];
	$open = static function (string $uid, bool $admin = false) use ($helper) {
		$GLOBALS['uid'] = $uid;
		$GLOBALS['events'] = [];
		$admin ? $_GET['admin'] = '' : $_GET = [];
		$helper::startApp(false);
		return $GLOBALS['events'];
	};

	// alice, auto-login with her stored credentials
	$events = $open('alice');
	check(\in_array('login alice@example.com', $events), 'alice was not logged in: ' . \implode(', ', $events));
	check(!\in_array('remember-me', $events), 'the app set remember-me');
	check('alice@example.com' === $actions->session, 'no session for alice');

	// alice again: her session is kept
	check([] === $open('alice'), 'alice\'s own session was ended or redone');

	// Nextcloud session gone, browser kept: bob logs in to Nextcloud on it
	$GLOBALS['userValues']['bob'] = [];
	$events = $open('bob');
	check(\in_array('logout alice@example.com', $events), 'alice\'s session was left to bob');
	check(null === $actions->session, 'bob has a session without logging in');
	check([] === $open('bob'), 'bob\'s (empty) state was reset again');

	// bob with stored credentials gets his own mailbox
	$GLOBALS['userValues']['bob'] = ['tachyon-email' => 'bob@example.com', 'passphrase' => 'bob-pw', 'tachyon-password' => 'bob-pw'];
	$actions->session = null;
	Cookies::clear('smncuid');
	$events = $open('bob');
	check('bob@example.com' === $actions->session, 'bob did not get his own session: ' . \implode(', ', $events));

	// An admin panel session goes with the user it was made for
	$GLOBALS['admins'] = ['alice'];
	$open('alice', true);
	check(isset(Cookies::$jar['smadmin']), 'alice (admin) did not get an admin panel session');
	$open('bob', true);
	check(!isset(Cookies::$jar['smadmin']), 'alice\'s admin panel session was left to bob');

	// A session from before this change (no mark) is not trusted
	Cookies::$jar = [];
	$actions->session = 'alice@example.com';
	$GLOBALS['userValues']['bob'] = [];
	$events = $open('bob');
	check(\in_array('logout alice@example.com', $events), 'an unmarked session was left to bob');

	// The mark can't be made without APP_SALT
	check(!\in_array(Cookies::$jar['smncuid'], ['bob', \hash('sha256', 'bob'), \md5('bob')], true), 'the mark is the plain user name');
}
