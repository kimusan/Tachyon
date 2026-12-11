<?php

// Run with: php test/search-keyword-atom.php
// A search by tag sent KEYWORD "tag" quoted; RFC 3501 makes the keyword an
// atom, and strict servers answer BAD. (SnappyMail 7c2d3b853)
spl_autoload_register(static function (string $class): void {
	$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/'.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

class KeywordSearchImap extends \MailSo\Imap\ImapClient
{
	public function hasCapability(string $sExtentionName): bool { return false; }
}

$imap = new KeywordSearchImap;
$imap->Settings = (new ReflectionClass(\MailSo\Imap\Settings::class))->newInstanceWithoutConstructor();
$criteria = static fn (string $search): string => (string) \MailSo\Imap\SearchCriterias::fromString($imap, 'INBOX', $search, false);

$cases = [
	'keyword=$label1' => 'KEYWORD $label1',
	'keyword=important' => 'KEYWORD important',
	'keyword=Work-2026.Q4' => 'KEYWORD Work-2026.Q4',
	// Not an atom: quoted as before
	'keyword=a"b' => 'KEYWORD "a\\"b"',
];
$failed = 0;
foreach ($cases as $search => $expected) {
	$actual = $criteria($search);
	if ($actual !== $expected) {
		echo "$search: expected '$expected', got '$actual'\n";
		++$failed;
	}
}
if ($failed) {
	exit(1);
}
echo "search-keyword-atom: ok\n";
