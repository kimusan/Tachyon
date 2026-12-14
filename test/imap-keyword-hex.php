<?php

// Run with: php test/imap-keyword-hex.php
// Thunderbird writes a non-ASCII keyword as "=xx" bytes ("perché" is
// "perch=c3=a9"), Tachyon read and wrote modified UTF-7: Thunderbird's tags
// showed garbled, and Tachyon's did not match them. Both forms are read now,
// new ones are written as Thunderbird does, and removing or searching a tag
// also covers the modified UTF-7 form written before.
// (SnappyMail 49c415106, 9e8a568a2, 33b992052)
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

	use MailSo\Imap\Enumerations\StoreAction;

	class KeywordImap extends \MailSo\Imap\ImapClient
	{
		public array $sent = [];
		public function hasCapability(string $sExtentionName) : bool { return false; }
		public function SendRequestGetResponse(string $sCommand, array $aParams = array()) : \MailSo\Imap\ResponseCollection
		{
			$this->sent[] = [$sCommand, $aParams];
			return new \MailSo\Imap\ResponseCollection;
		}
	}
	$imap = new KeywordImap;
	$imap->Settings = (new ReflectionClass(\MailSo\Imap\Settings::class))->newInstanceWithoutConstructor();

	// Reading: Thunderbird's form, the old modified UTF-7 form, plain ones
	$decode = fn(string $flag) => class_exists(\MailSo\Imap\Flag::class) ? \MailSo\Imap\Flag::decode($flag) : \MailSo\Base\Utils::Utf7ModifiedToUtf8($flag);
	check('perché' === $decode('perch=c3=a9'), "Thunderbird's \"perch=c3=a9\" reads as ".$decode('perch=c3=a9'));
	check('Entwürfe' === $decode('Entw&APw-rfe'), 'the modified UTF-7 form no longer reads');
	check('$label1' === $decode('$label1') && 'a=b' === $decode('a=b'), 'a plain keyword is changed');

	// Writing: as Thunderbird does; removing also takes the old form
	$store = function (string $flag, StoreAction $action) use ($imap) : array {
		$imap->sent = [];
		$imap->MessageStoreFlag(new \MailSo\Imap\SequenceSet([1]), [$flag], $action);
		return $imap->sent[0][1][2];
	};
	check(['perch=c3=a9'] === $store('perché', StoreAction::ADD_FLAGS), 'a new tag is not written as Thunderbird does: '.json_encode($store('perché', StoreAction::ADD_FLAGS)));
	check(['perch=c3=a9', 'perch&AOk-'] === $store('perché', StoreAction::REMOVE_FLAGS_SILENT), 'removing a tag leaves its old form: '.json_encode($store('perché', StoreAction::REMOVE_FLAGS_SILENT)));
	check(['$label1'] === $store('$label1', StoreAction::REMOVE_FLAGS), 'a plain keyword is changed on removal');

	// Searching finds either form
	$criteria = static fn (string $search): string => (string) \MailSo\Imap\SearchCriterias::fromString($imap, 'INBOX', $search, false);
	check('OR KEYWORD perch=c3=a9 KEYWORD perch&AOk-' === $criteria('keyword=perché'), 'a search finds only one form: '.$criteria('keyword=perché'));
	check('KEYWORD $label1' === $criteria('keyword=$label1'), 'a plain keyword search changed: '.$criteria('keyword=$label1'));

	echo "imap-keyword-hex: ok\n";
}
