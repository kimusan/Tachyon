<?php

// Run with: php test/imap-sequence-and-flags.php   (needs mbstring and intl, e.g. in the web container)
// Two more ways to put extra IMAP commands onto the line:
// - SequenceSet checked arrays only, so FolderInformation's flagsUids sent as a
//   string ("1 (FLAGS)\r\nX1 EXPUNGE") reached FETCH unchanged, and the user
//   could run commands Tachyon itself refuses (the demo account's delete, an
//   APPEND with labs.allow_message_append off).
// - APPEND took its flags without the atom check STORE has, and the account
//   import copies them from the other account's server.
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

function refused(callable $fn): bool
{
	try {
		$fn();
	} catch (\InvalidArgumentException $e) {
		return true;
	} catch (\Throwable $e) {
		// Something else failed: no server is connected in this test
	}
	return false;
}

use MailSo\Imap\SequenceSet;

$evil = "1 (FLAGS)\r\nX1 EXPUNGE";
check('1' === (string) new SequenceSet($evil), 'string with commands: ' . json_encode((string) new SequenceSet($evil)));
check('1:3' === (string) new SequenceSet(['1', '2', "3\r\nX1 EXPUNGE"]), 'array with a line break');
// What Tachyon itself sends stays as it was
check('1:*' === (string) new SequenceSet('1:*', false), '1:* changed');
check('1,3:5,*' === (string) new SequenceSet('1,3:5,*'), 'a set as a string changed');

class OfflineImap extends \MailSo\Imap\ImapClient
{
	public array $capabilities = [];
	public function hasCapability(string $sExtentionName): bool { return \in_array($sExtentionName, $this->capabilities); }
}
$imap = new OfflineImap;
$imap->Settings = (new ReflectionClass(\MailSo\Imap\Settings::class))->newInstanceWithoutConstructor();
check(refused(function () use ($imap, $evil) { foreach ($imap->FetchIterate(['FLAGS'], $evil, true) as $x) {} }),
	'FETCH took a range with a line break');

// APPEND and REPLACE refuse what is not a flag, before anything is sent
$stream = fopen('php://memory', 'r+');
fwrite($stream, 'x');
rewind($stream);
foreach (["a\r\nX1 DELETE INBOX", 'two words'] as $flag) {
	check(refused(fn() => $imap->MessageAppendStream('INBOX', $stream, 1, ['\\Seen', $flag])),
		'APPEND took ' . json_encode($flag));
	$imap->capabilities = ['REPLACE'];
	check(refused(fn() => $imap->MessageReplaceStream('INBOX', 7, $stream, 1, ['\\Seen', $flag])),
		'REPLACE took ' . json_encode($flag));
	$imap->capabilities = [];
}
check(!refused(fn() => $imap->MessageAppendStream('INBOX', $stream, 1, ['\\Seen', '$Label1'])),
	'APPEND refused ordinary flags');

echo "ok\n";
