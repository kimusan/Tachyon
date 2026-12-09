<?php

namespace Tachyon\Providers;

class Storage extends \Tachyon\Providers\AbstractProvider
{
	/**
	 * @var \Tachyon\Providers\Storage\IStorage
	 */
	private $oDriver;

	public function __construct(\Tachyon\Providers\Storage\IStorage $oDriver)
	{
		$this->oDriver = $oDriver;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	private function verifyAccount($mAccount, int $iStorageType) : bool
	{
		return \Tachyon\Providers\Storage\Enumerations\StorageType::NOBODY === $iStorageType
			|| $mAccount instanceof \Tachyon\Model\Account
			|| \is_string($mAccount);
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 * @param mixed $sValue
	 */
	public function Put($mAccount, int $iStorageType, string $sKey, string $sValue) : bool
	{
		return $this->verifyAccount($mAccount, $iStorageType)
			? $this->oDriver->Put($mAccount, $iStorageType, $sKey, $sValue)
			: false;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 * @param mixed $mDefault = false
	 *
	 * @return mixed
	 */
	public function Get($mAccount, int $iStorageType, string $sKey, $mDefault = false)
	{
		return $this->verifyAccount($mAccount, $iStorageType)
			? $this->oDriver->Get($mAccount, $iStorageType, $sKey, $mDefault)
			: $mDefault;
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	public function Clear($mAccount, int $iStorageType, string $sKey) : bool
	{
		return $this->verifyAccount($mAccount, $iStorageType)
			? $this->oDriver->Clear($mAccount, $iStorageType, $sKey)
			: false;
	}

	/**
	 * @param \Tachyon\Model\Account|string $mAccount
	 */
	public function DeleteStorage($mAccount) : bool
	{
		return $this->oDriver->DeleteStorage($mAccount);
	}

	/**
	 * @param \Tachyon\Model\Account|string|null $mAccount
	 */
	public function GenerateFilePath($mAccount, int $iStorageType, bool $bMkDir = false) : string
	{
		return $this->oDriver->GenerateFilePath($mAccount, $iStorageType, $bMkDir);
	}

	/**
	 * See FileStorage::MigrateLegacyFolder(); other drivers have nothing to move
	 */
	public function MigrateLegacyFolder(string $sEmail, callable $fOwns) : void
	{
		\method_exists($this->oDriver, 'MigrateLegacyFolder')
			&& $this->oDriver->MigrateLegacyFolder($sEmail, $fOwns);
	}

	public function IsActive() : bool
	{
		return true;
	}

	public function IsLocal() : bool
	{
		return $this->oDriver->IsLocal();
	}

	public function GC() : void
	{
		$this->oDriver->GC();
	}
}
