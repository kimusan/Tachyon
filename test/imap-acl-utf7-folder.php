<?php

// Run with: php test/imap-acl-utf7-folder.php
// On a server without UTF8=ACCEPT, the MYRIGHTS and GETACL answers name the
// folder in modified UTF-7, and Tachyon compared that with the UTF-8 name: for
// a folder like "Entwürfe" no answer matched and its rights came back empty.
// (SnappyMail 83e740655)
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

	// A server without UTF8=ACCEPT: folder names go both ways in modified UTF-7
	class AclImap extends \MailSo\Imap\ImapClient
	{
		public array $sent = [];
		public function hasCapability(string $sExtentionName) : bool { return 'ACL' === $sExtentionName; }
		public function ACLAllow(string $sFolderName, string $command) : bool { return true; }
		public function SendRequestGetResponse(string $sCommand, array $aParams = array()) : \MailSo\Imap\ResponseCollection
		{
			$this->sent[] = $sCommand.' '.implode(' ', $aParams);
			$responses = new \MailSo\Imap\ResponseCollection;
			$response = new \MailSo\Imap\Response;
			$response->ResponseType = \MailSo\Imap\Enumerations\ResponseType::UNTAGGED;
			$response->ResponseList = 'MYRIGHTS' === $sCommand
				? ['*', 'MYRIGHTS', 'Entw&APw-rfe', 'lrswipkxtea']
				: ['*', 'ACL', 'Entw&APw-rfe', 'me@example.com', 'lrswipkxtea', 'bob@example.com', 'lr'];
			$responses->append($response);
			return $responses;
		}
	}

	$imap = new AclImap;
	$imap->Settings = (new ReflectionClass(\MailSo\Imap\Settings::class))->newInstanceWithoutConstructor();
	$imap->Settings->username = 'me@example.com';

	$rights = $imap->FolderMyRights('Entwürfe');
	check(str_contains($imap->sent[0], '"Entw&APw-rfe"'), 'the folder is not sent in modified UTF-7: '.$imap->sent[0]);
	check($rights->hasRight('a') && $rights->hasRight('r'), 'my rights on a folder with a non-ASCII name are empty');

	$acl = $imap->FolderGetACL('Entwürfe');
	check(2 === count($acl) && 'bob@example.com' === $acl[1]->identifier(), 'the other users\' rights are missing');

	echo "imap-acl-utf7-folder: ok\n";
}
