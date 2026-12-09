<?php

namespace Tachyon\Providers\Storage;

use Tachyon\Providers\Storage\Enumerations\StorageType;

class FileStorage implements \Tachyon\Providers\Storage\IStorage
{
	use \MailSo\Log\Inherit;

	protected string $sDataPath;

	private bool $bLocal;

	public function __construct(string $sStoragePath, bool $bLocal = false)
	{
		$this->sDataPath = \rtrim(\trim($sStoragePath), '\\/');
		$this->bLocal = $bLocal;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	public function Put($mAccount, int $iStorageType, string $sKey, string $sValue) : bool
	{
		$sFileName = $this->generateFileName($mAccount, $iStorageType, $sKey, true);
		try {
			// Atomic: requests run in parallel, and one reading a session record
			// while another rewrote it found it empty and ended the session (#198)
			$sFileName && \Tachyon\Utils::saveFile($sFileName, $sValue, true);
			return true;
		} catch (\Throwable $e) {
			\Tachyon\Util\Log::warning('FileStorage', $e->getMessage());
		}
		return false;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 * @param mixed $mDefault = false
	 *
	 * @return mixed
	 */
	public function Get($mAccount, int $iStorageType, string $sKey, $mDefault = false)
	{
		$mValue = false;
		$sFileName = $this->generateFileName($mAccount, $iStorageType, $sKey);
		if ($sFileName && \file_exists($sFileName)) {
			$mValue = \file_get_contents($sFileName);
			// There but unreadable, an owner left wrong by a restore say, is not
			// missing: two-factor-auth would read that as "no second factor".
			if (false === $mValue) {
				\Tachyon\Util\Log::warning('FileStorage', "unreadable {$sFileName}");
				$mValue = '';
			}
			// Update mtime to prevent garbage collection
			if (StorageType::SESSION === $iStorageType) {
				\touch($sFileName);
			}
		}
		return false === $mValue ? $mDefault : $mValue;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	public function Clear($mAccount, int $iStorageType, string $sKey) : bool
	{
		$sFileName = $this->generateFileName($mAccount, $iStorageType, $sKey);
		return $sFileName && \file_exists($sFileName) && \unlink($sFileName);
	}

	/**
	 * @param \Tachyon\Model\Account|string $mAccount
	 */
	public function DeleteStorage($mAccount) : bool
	{
		$sPath = $this->generateFileName($mAccount, StorageType::CONFIG, '');
		if ($sPath && \is_dir($sPath)) {
			\MailSo\Base\Utils::RecRmDir($sPath);
		}
		return true;
	}

	public function IsLocal() : bool
	{
		return $this->bLocal;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	public function GenerateFilePath($mAccount, int $iStorageType, bool $bMkDir = false) : string
	{
		$sEmail = $sSubFolder = $sFilePath = '';
		if (null === $mAccount || StorageType::NOBODY === $iStorageType) {
			$sFilePath = $this->sDataPath.'/__nobody__/';
		} else {
			if ($mAccount instanceof \Tachyon\Model\MainAccount) {
				$sEmail = $mAccount->Email();
			} else if ($mAccount instanceof \Tachyon\Model\AdditionalAccount) {
				$sEmail = $mAccount->ParentEmail();
				if ($this->bLocal) {
					$sSubFolder = $mAccount->Email();
				}
			} else if (\is_string($mAccount)) {
				$sEmail = $mAccount;
			}

			if ($sEmail) {
				// these are never local
				if (StorageType::SIGN_ME === $iStorageType) {
					$sSubFolder = '.sign_me';
				} else if (StorageType::SESSION === $iStorageType) {
					$sSubFolder = '.sessions';
				} else if (StorageType::PGP === $iStorageType) {
					$sSubFolder = '.pgp';
				} else if (StorageType::ROOT === $iStorageType) {
					$sSubFolder = '';
				}
			}

			switch ($iStorageType)
			{
				case StorageType::CONFIG:
				case StorageType::SIGN_ME:
				case StorageType::SESSION:
				case StorageType::PGP:
				case StorageType::ROOT:
					if (empty($sEmail)) {
						return '';
					}
					if (\is_dir("{$this->sDataPath}/cfg")) {
						\Tachyon\Util\Upgrade::FileStorage($this->sDataPath);
					}
					$sFilePath = $this->accountPath($sEmail) . '/';
					if ($sSubFolder) {
						$sLegacy = $sFilePath . \MailSo\Base\Utils::SecureFileName($sSubFolder) . '/';
						$sFilePath .= \MailSo\Base\Utils::EncodeFileName($sSubFolder) . '/';
						// An additional account's folder was named the old way
						// too. It belongs to the same user, so a copy leaks
						// nothing, and unlike a move it leaves the folder to a
						// sibling account whose name mapped to it as well.
						if ($sLegacy !== $sFilePath && !\is_dir($sFilePath) && \is_dir($sLegacy)) {
							static::copyDir($sLegacy, $sFilePath);
						}
					}
					break;
				default:
					throw new \Exception("Invalid storage type {$iStorageType}");
			}
		}

		$bMkDir && !empty($sFilePath) && \MailSo\Base\Utils::mkdir($sFilePath);

		return $sFilePath;
	}

	/**
	 * The folder of an account, without the trailing slash. $bLegacy gives
	 * the name SecureFileName() made, which several logins could share.
	 */
	private function accountPath(string $sEmail, bool $bLegacy = false) : string
	{
		$fName = $bLegacy
			? [\MailSo\Base\Utils::class, 'SecureFileName']
			: [\MailSo\Base\Utils::class, 'EncodeFileName'];
		$aEmail = \explode('@', $sEmail ?: 'nobody@unknown.tld');
		$sDomain = \trim(1 < \count($aEmail) ? \array_pop($aEmail) : '');
		return $this->sDataPath
			.'/'.$fName($sDomain ?: 'unknown.tld')
			.'/'.$fName(\implode('@', $aEmail) ?: '.unknown');
	}

	/**
	 * Folders used to be named with SecureFileName(), which turned + & : |
	 * and more into "-", so alice+tag@ and alice-tag@ shared one
	 * (GHSA-m3v9-gh63-3jc8). For a login whose folder name changed, the old
	 * folder is moved to the new name, but only when $fOwns accepts the
	 * .cryptkey in it: the folder may just as well be the other login's.
	 * Without that proof the login starts with an empty folder.
	 *
	 * @param callable $fOwns function(string $sSealedCryptKey) : bool
	 */
	public function MigrateLegacyFolder(string $sEmail, callable $fOwns) : void
	{
		$sNew = $this->accountPath($sEmail);
		$sOld = $this->accountPath($sEmail, true);
		if ($sNew === $sOld || \is_dir($sNew) || !\is_dir($sOld)) {
			return;
		}
		$sSealed = \is_file("{$sOld}/.cryptkey") ? (string) \file_get_contents("{$sOld}/.cryptkey") : '';
		if (!\strlen($sSealed) || !$fOwns($sSealed)) {
			\Tachyon\Util\Log::notice('FileStorage', "{$sOld} not moved for {$sEmail}: its .cryptkey does not prove it is this login's");
			return;
		}
		\MailSo\Base\Utils::mkdir(\dirname($sNew));
		// A parallel request may have moved it already
		if (!@\rename($sOld, $sNew) && !\is_dir($sNew)) {
			\Tachyon\Util\Log::warning('FileStorage', "could not move {$sOld} to {$sNew}");
		}
	}

	private static function copyDir(string $sFrom, string $sTo) : void
	{
		\MailSo\Base\Utils::mkdir($sTo);
		foreach (new \FilesystemIterator($sFrom, \FilesystemIterator::SKIP_DOTS) as $oItem) {
			$sTarget = $sTo . '/' . $oItem->getFilename();
			$oItem->isDir() && !$oItem->isLink()
				? static::copyDir($oItem->getPathname(), $sTarget)
				: \copy($oItem->getPathname(), $sTarget);
		}
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	protected function generateFileName($mAccount, int $iStorageType, string $sKey, bool $bMkDir = false) : string
	{
		$sFilePath = $this->GenerateFilePath($mAccount, $iStorageType, $bMkDir);
		if ($sFilePath) {
			if (StorageType::NOBODY === $iStorageType) {
				$sFilePath .= \sha1($sKey ?: \time());
			} else {
				$sFilePath .= ($sKey ? \MailSo\Base\Utils::SecureFileName($sKey) : '');
			}
		}
		return $sFilePath;
	}

	public function GC() : void
	{
		\clearstatcache();
		foreach (\glob("{$this->sDataPath}/*", GLOB_ONLYDIR) as $sDomain) {
			foreach (\glob("{$sDomain}/*", GLOB_ONLYDIR) as $sLocal) {
				\MailSo\Base\Utils::RecTimeDirRemove("{$sLocal}/.sign_me", 3600 * 24 * 30); // 30 days
				\MailSo\Base\Utils::RecTimeDirRemove("{$sLocal}/.sessions", 3600 * 3); // 3 hours
			}
		}
	}
}
