<?php

// Run with: php test/smtp-error-before-connect.php
// When sending failed before the SMTP connection was made (no domain, a
// plugin hook throwing), the error handler read $oSmtpClient->Settings, which
// was not set yet, and its Error replaced the real one.
// (SnappyMail d0b353940)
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

	class EarlyFailureAccount extends \Tachyon\Model\MainAccount
	{
		public static ?\Throwable $failure = null;
		public function SmtpConnectAndLogin(\Tachyon\Plugins\Manager $oPlugins, \MailSo\Smtp\SmtpClient $oSmtpClient) : bool
		{
			throw static::$failure;
		}
		public function Email() : string { return 'me@example.com'; }
	}
	class NoHooks extends \Tachyon\Plugins\Manager
	{
		public function __construct() {}
		public function RunHook(string $sHookName, array $aArg = array(), bool $bLogHook = true) : self { return $this; }
	}
	class SendActions extends \Tachyon\Actions
	{
		public function __construct() { $this->oPlugins = new NoHooks; }
	}

	$message = new \MailSo\Mime\Message;
	$message->SetTo(new \MailSo\Mime\EmailCollection('bob@example.com'));
	$send = function (\Throwable $failure) use ($message) : \Throwable {
		EarlyFailureAccount::$failure = $failure;
		$account = (new ReflectionClass(EarlyFailureAccount::class))->newInstanceWithoutConstructor();
		$stream = fopen('php://memory', 'r+');
		$size = 0;
		try {
			(new ReflectionMethod(SendActions::class, 'smtpSendMessage'))->invokeArgs(new SendActions, [$account, $message, &$stream, &$size]);
		} catch (\Throwable $e) {
			return $e;
		}
		throw new RuntimeException('sending did not fail');
	};

	$e = $send(new \RuntimeException('no domain for this address'));
	check($e instanceof \RuntimeException && 'no domain for this address' === $e->getMessage(),
		'the real error is replaced by '.get_class($e).': '.$e->getMessage());
	$e = $send(new \MailSo\Net\Exceptions\SocketCanNotConnectToHostException);
	check($e instanceof \Tachyon\Exceptions\ClientException && \Tachyon\Notifications::ConnectionError === $e->getCode(),
		'a connection failure is not ConnectionError: '.get_class($e).': '.$e->getMessage());

	echo "smtp-error-before-connect: ok\n";
}
