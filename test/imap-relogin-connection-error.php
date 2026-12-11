<?php

// Run with: php test/imap-relogin-connection-error.php
// Every request logs in to IMAP again. A read or write failure on the socket
// during that login was reported as AuthError, as if the password were wrong,
// rather than ConnectionError. The login form already told them apart.
// (SnappyMail 69d3cb918)
namespace Tachyon\Util {
	abstract class Log
	{
		public static function __callStatic(string $name, array $arguments) : void {}
	}
}

namespace {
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

	class FailingAccount extends \Tachyon\Model\MainAccount
	{
		public static ?\Throwable $failure = null;
		public function ImapConnectAndLogin(\Tachyon\Plugins\Manager $oPlugins, \MailSo\Imap\ImapClient $oImapClient, \Tachyon\Config\Application $oConfig) : bool
		{
			throw static::$failure;
		}
	}
	class ReloginActions extends \Tachyon\Actions
	{
		public function __construct()
		{
			$this->oPlugins = (new ReflectionClass(\Tachyon\Plugins\Manager::class))->newInstanceWithoutConstructor();
			$this->oConfig = (new ReflectionClass(\Tachyon\Config\Application::class))->newInstanceWithoutConstructor();
		}
		public function getAccountFromToken(bool $bThrowExceptionOnFalse = true) : ?\Tachyon\Model\Account
		{
			return (new ReflectionClass(FailingAccount::class))->newInstanceWithoutConstructor();
		}
		public function ImapClient() : \MailSo\Imap\ImapClient { return new \MailSo\Imap\ImapClient; }
		public function relogin() { return $this->initMailClientConnection(); }
	}

	$code = function (\Throwable $failure) : int {
		FailingAccount::$failure = $failure;
		try {
			(new ReloginActions)->relogin();
		} catch (\Tachyon\Exceptions\ClientException $e) {
			return $e->getCode();
		}
		return 0;
	};
	$connection = \Tachyon\Notifications::ConnectionError;
	foreach ([new \MailSo\Net\Exceptions\SocketReadException, new \MailSo\Net\Exceptions\SocketReadTimeoutException,
		new \MailSo\Net\Exceptions\SocketWriteException, new \MailSo\Net\Exceptions\SocketCanNotConnectToHostException] as $failure
	) {
		check($connection === $code($failure), get_class($failure).' is reported as '.$code($failure).', not ConnectionError');
	}
	check(\Tachyon\Notifications::AuthError === $code(new \MailSo\Imap\Exceptions\LoginBadCredentialsException), 'a refused login is no longer AuthError');

	echo "imap-relogin-connection-error: ok\n";
}
