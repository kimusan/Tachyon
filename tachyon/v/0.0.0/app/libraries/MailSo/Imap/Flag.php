<?php

/*
 * This file is part of MailSo.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MailSo\Imap;

/**
 * Keywords with non-ASCII characters. IMAP has no encoding for them: older
 * clients (and Tachyon before) used modified UTF-7, Thunderbird now writes
 * every non-ASCII byte as "=xx", so "perché" is "perch=c3=a9".
 * Ported from SnappyMail's Flag (49c415106, 9e8a568a2).
 */
abstract class Flag
{
	/**
	 * A keyword as the server has it, in UTF-8
	 */
	public static function decode(string $sFlag) : string
	{
		if (\preg_match('/=[89a-f][0-9a-f]/i', $sFlag)) {
			$sDecoded = \preg_replace_callback('/=([89a-f][0-9a-f])/i', fn($m) => \hex2bin($m[1]), $sFlag);
			if (\mb_check_encoding($sDecoded, 'UTF-8')) {
				return $sDecoded;
			}
		}
		return \MailSo\Base\Utils::Utf7ModifiedToUtf8($sFlag);
	}

	/**
	 * A UTF-8 keyword as it goes to the server, the way Thunderbird writes it
	 */
	public static function encode(string $sFlag) : string
	{
		return \preg_replace_callback('/[\x80-\xff]/', fn($m) => '=' . \bin2hex($m[0]), $sFlag);
	}

	/**
	 * The forms a keyword may have on the server: the current one, and the
	 * modified UTF-7 one written before, to remove or find both
	 */
	public static function forms(string $sFlag) : array
	{
		return \array_values(\array_unique([static::encode($sFlag), \MailSo\Base\Utils::Utf8ToUtf7Modified($sFlag)]));
	}
}
