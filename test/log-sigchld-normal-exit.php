<?php

// Run with: php test/log-sigchld-normal-exit.php (needs the pcntl extension)
// With pcntl loaded, every gpg or openssl process that ended normally was
// logged as "Caught SIGCHLD" at LOG_CRIT. (SnappyMail 70e6e1408)
spl_autoload_register(static function (string $class): void {
	$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/'.str_replace('\\', '/', $class).'.php';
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

if (!defined('SIGCHLD')) {
	echo "log-sigchld-normal-exit: skipped, no pcntl\n";
	exit;
}

class RecordingLogger extends \MailSo\Log\Logger
{
	public array $lines = [];
	public function Write(string $sDesc, int $iType = \LOG_INFO, string $sName = '', bool $bDiplayCrLf = false) : bool
	{
		$this->lines[] = [$iType, $sDesc];
		return true;
	}
}

$logger = new RecordingLogger;
$logger->signalHandler(SIGCHLD, ['signo' => SIGCHLD, 'status' => 0, 'pid' => 123]);
check([] === $logger->lines, 'a child that ended normally is logged: '.json_encode($logger->lines));

$logger->signalHandler(SIGCHLD, ['signo' => SIGCHLD, 'status' => 2, 'pid' => 123]);
check(1 === count($logger->lines) && LOG_CRIT === $logger->lines[0][0], 'a child that failed is no longer logged');

echo "log-sigchld-normal-exit: ok\n";
