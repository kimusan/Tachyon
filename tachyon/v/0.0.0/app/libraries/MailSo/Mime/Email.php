<?php

/*
 * This file is part of MailSo.
 *
 * (c) 2014 Usenko Timur
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MailSo\Mime;

use MailSo\Base\Utils;

/**
 * @category MailSo
 * @package Mime
 */
class Email implements \JsonSerializable
{
	/**
	 * display-name https://datatracker.ietf.org/doc/html/rfc2822#section-3.4
	 */
	private string $sDisplayName;

	/**
	 * addr-spec https://datatracker.ietf.org/doc/html/rfc2822#section-3.4.1
	 */
	private string $sEmail;

	private Enumerations\DkimStatus $sDkimStatus = Enumerations\DkimStatus::NONE;

	/**
	 * @throws \ValueError
	 */
	function __construct(string $sEmail, string $sDisplayName = '')
	{
		if (!\strlen(\trim($sEmail)) && !\strlen(\trim($sDisplayName))) {
			throw new \ValueError;
		}

		$this->sEmail = \Tachyon\Util\IDN::emailToAscii(Utils::Trim($sEmail));

		$this->sDisplayName = Utils::Trim($sDisplayName);
	}

	/**
	 * Parses one mailbox in a single pass over the raw header text, per
	 * RFC 5322: quoted-strings and nested comments with backslash escapes,
	 * one angle-addr. A mailbox with more than one angle-addr is invalid, so
	 * it keeps its name and no address. Encoded words are decoded only in
	 * the name, after the structure is known.
	 *
	 * @throws \ValueError
	 */
	public static function Parse(string $sEmailAddress) : self
	{
		$sPhrase = '';
		// the phrase without quoted-strings, to look for a bare address in
		$sBare = '';
		$aAddresses = [];
		$iLen = \strlen($sEmailAddress);
		for ($i = 0; $i < $iLen; ++$i) {
			$sChar = $sEmailAddress[$i];
			if ('"' === $sChar) {
				// quoted-string: name text, never an address
				for (++$i; $i < $iLen && '"' !== $sEmailAddress[$i]; ++$i) {
					if ('\\' === $sEmailAddress[$i]) {
						++$i;
					}
					$sPhrase .= $sEmailAddress[$i] ?? '';
				}
				$sBare .= ' ';
			} else if ('(' === $sChar) {
				// comment, dropped
				for ($iDepth = 1, ++$i; $i < $iLen && $iDepth; ++$i) {
					$sChar = $sEmailAddress[$i];
					if ('\\' === $sChar) {
						++$i;
					} else if ('(' === $sChar) {
						++$iDepth;
					} else if (')' === $sChar) {
						--$iDepth;
					}
				}
				--$i;
				$sPhrase .= ' ';
				$sBare .= ' ';
			} else if ('<' === $sChar) {
				$iEnd = \strpos($sEmailAddress, '>', $i);
				$iEnd = false === $iEnd ? $iLen : $iEnd;
				$aAddresses[] = \substr($sEmailAddress, $i + 1, $iEnd - $i - 1);
				$i = $iEnd;
				$sPhrase .= ' ';
				$sBare .= ' ';
			} else {
				if ('\\' === $sChar) {
					$sChar = $sEmailAddress[++$i] ?? '';
				}
				$sPhrase .= $sChar;
				$sBare .= $sChar;
			}
		}

		$sEmail = '';
		if (1 === \count($aAddresses)) {
			$sEmail = $aAddresses[0];
		} else if (!$aAddresses) {
			// No angle-addr: the first word outside quotes that looks like an
			// address, as in "john@example.com" or a sloppy "John john@example.com"
			foreach (\preg_split('/\s+/', $sBare, -1, \PREG_SPLIT_NO_EMPTY) as $sWord) {
				$sWord = \ltrim($sWord, '@');
				$iAt = \strpos($sWord, '@');
				if ($iAt && $iAt < \strlen($sWord) - 1) {
					$sEmail = $sWord;
					$iPos = \strpos($sPhrase, $sWord);
					$sPhrase = \substr_replace($sPhrase, '', $iPos, \strlen($sWord));
					break;
				}
			}
		}

		$sEmail = \rtrim(\trim(\trim($sEmail), '<>'), '.');
		$sName = \trim(\preg_replace('/\s+/', ' ', $sPhrase));
		$sName = \trim(Utils::DecodeHeaderValue($sName));
		$sName = \trim($sName, '"\'');

		return new self($sEmail, $sName);
	}

	public function GetEmail(bool $bUtf8 = false) : string
	{
		return $bUtf8 ? \Tachyon\Util\IDN::emailToUtf8($this->sEmail) : $this->sEmail;
	}

	public function GetDisplayName() : string
	{
		return $this->sDisplayName;
	}

	public function getLocalPart() : string
	{
		return Utils::getEmailAddressLocalPart($this->sEmail);
	}

	public function GetDomain(bool $bIdn = false) : string
	{
		return Utils::getEmailAddressDomain($this->GetEmail($bIdn));
	}

	public function SetDkimStatus(string $sDkimStatus)
	{
		$this->sDkimStatus = Enumerations\DkimStatus::normalizeValue($sDkimStatus);
	}

	public function ToString(bool $bConvertSpecialsName = false, bool $bUtf8 = false) : string
	{
		$sReturn = '';
		if (\strlen($this->sEmail)) {
			$sReturn = $this->GetEmail($bUtf8);
			$sDisplayName = $this->sDisplayName;
			if (\strlen($sDisplayName)) {
				$sDisplayName = \str_replace('"', '\"', $sDisplayName);
				if ($bConvertSpecialsName) {
					$sDisplayName = Utils::EncodeHeaderValue($sDisplayName);
				}
				$sReturn = '"'.$sDisplayName.'" <'.$sReturn.'>';
			}
		}
		return $sReturn;
	}

	public function __toString() : string
	{
		return $this->ToString();
	}

	#[\ReturnTypeWillChange]
	public function jsonSerialize()
	{
		return array(
			'@Object' => 'Object/Email',
			'name' => Utils::Utf8Clear($this->sDisplayName),
			'email' => Utils::Utf8Clear(\Tachyon\Util\IDN::emailToDisplay($this->sEmail)),
			'dkimStatus' => $this->sDkimStatus->value
		);
	}
}
