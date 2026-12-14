<?php

namespace Tachyon\Actions;

use Tachyon\Enumerations\Capa;
use Tachyon\Exceptions\ClientException;

trait Contacts
{
	protected ?\Tachyon\Providers\AddressBook $oAddressBookProvider = null;

	public function AddressBookProvider(?\Tachyon\Model\Account $oAccount = null): \Tachyon\Providers\AddressBook
	{
		if (null === $this->oAddressBookProvider) {
			$oDriver = null;
			try {
//				if ($this->oConfig->Get('contacts', 'enable', false)) {
				if ($this->GetCapa(Capa::CONTACTS)) {
					$oDriver = $this->fabrica('address-book', $oAccount);
				}
				if ($oAccount && $oDriver) {
					$oDriver->SetEmail($this->GetMainEmail($oAccount));
					try {
						$oDriver->setDAVClientConfig($this->getContactsSyncData($oAccount));
					} catch (ClientException $e) {
						if (\Tachyon\Notifications::CryptKeyError !== $e->getCode()) {
							throw $e;
						}
						// Only the sync password needs the key: the address book is
						// shown, and sync waits until the key is unlocked again
						// (DoContactsSync asks for that)
						\Tachyon\Util\LOG::notice('AddressBook', 'CardDAV sync is off while the CryptKey is locked');
						$oDriver->setDAVClientConfig(null);
					}
				}
			} catch (\Throwable $e) {
				\Tachyon\Util\LOG::error('AddressBook', $e->getMessage()."\n".$e->getTraceAsString());
				$oDriver = null;
//				$oDriver = new \Tachyon\Providers\AddressBook\PdoAddressBook();
			}
			$this->oAddressBookProvider = new \Tachyon\Providers\AddressBook($oDriver);
			$this->oAddressBookProvider->SetLogger($this->oLogger);
		}

		return $this->oAddressBookProvider;
	}

	public function DoSaveContactsSyncData() : array
	{
		$oAccount = $this->getAccountFromToken();

		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		if (!$oAddressBookProvider || !$oAddressBookProvider->IsActive()) {
			return $this->FalseResponse();
		}

		$sPassword = $this->GetActionParam('Password', '');
		// Turning sync off stays possible when the admin has disallowed it
		if (\intval($this->GetActionParam('Mode', '0')) && \strlen(\trim($this->GetActionParam('Url', '')))) {
			$this->requireDavSync('contacts');
		}

		$mData = $this->getContactsSyncData($oAccount);

		$bResult = $this->setContactsSyncData($oAccount, array(
			'Mode' => \intval($this->GetActionParam('Mode', '0')),
			'User' => $this->GetActionParam('User', ''),
			'Password' => static::APP_DUMMY === $sPassword
				? (isset($mData['Password']) ? $mData['Password'] : '')
				: $sPassword,
			'Url' => $this->GetActionParam('Url', '')
		));

		return $this->DefaultResponse($bResult);
	}

	public function DoTestContactsSyncData() : array
	{
		if (!$this->GetCapa(Capa::CONTACTS)) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, null, 'Disallowed');
		}
		$this->requireDavSync('contacts');

		$oAccount = $this->getAccountFromToken();

		$sPassword = $this->GetActionParam('Password', '');
		if (static::APP_DUMMY === $sPassword) {
			$mData = $this->getContactsSyncData($oAccount);
			$sPassword = isset($mData['Password']) ? $mData['Password'] : '';
		}
		/**
		 * The password goes straight to the DAV client as the HTTP credential, so
		 * it has to stay plaintext here. Encrypting is for storage, and
		 * getContactsSyncData decrypts again on the way back out, so encrypting at
		 * this point authenticated with ciphertext and every test failed.
		 */

		$oDriver = $this->fabrica('address-book', $oAccount);
		if (!$oDriver) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, null, 'No driver');
		}
		$oDriver->SetEmail($this->GetMainEmail($oAccount));
		$oDriver->setDAVClientConfig([
			'Mode' => 2, // readonly
			'User' => $this->GetActionParam('User', ''),
			'Password' => $sPassword,
			'Url' => $this->GetActionParam('Url', '')
		]);

		$oClient = $oDriver->getDavClient();
		if (!$oClient) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, null, 'No client');
		}
		// Only the status reaches the user, never what the server answered: the
		// URL is the user's, and may be pointed at anything the server can reach
		try {
			$oClient->propFind($oClient->urlPath, [
				'{DAV:}getlastmodified',
				'{DAV:}resourcetype',
				'{DAV:}getetag'
			], 1);
		} catch (\Tachyon\Util\HTTP\Exception $oException) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, $oException,
				"The server answered HTTP {$oException->getCode()}");
		} catch (\Throwable $oException) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, $oException,
				'No address book found at this address');
		}

		return $this->TrueResponse();
	}

	public function DoContactsSync() : array
	{
		$oAccount = $this->getAccountFromToken();
		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		if (!$oAddressBookProvider) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, null, 'No AddressBookProvider');
		}
		$this->requireDavSync('contacts');
		// With the CryptKey locked this throws CryptKeyError, which asks the
		// user to unlock it; the provider above just leaves sync off
		$this->getContactsSyncData($oAccount);
		\ignore_user_abort(true);
		\Tachyon\Util\HTTP\Stream::start(/*$binary = false*/);
		\Tachyon\Util\HTTP\Stream::JSON(['messsage'=>'start']);
		if (!$oAddressBookProvider->Sync()) {
			throw new ClientException(\Tachyon\Notifications::ContactsSyncError, null, 'AddressBookProvider->Sync() failed');
		}
		// Reported rather than a bare true. A contact that fails to parse is
		// skipped and the sync still succeeded, so the only evidence was a line
		// in the debug log and a contact that quietly never appeared.
		return $this->DefaultResponse(['Result' => true, 'Skipped' => $oAddressBookProvider->SyncSkipped()]);
	}

	/**
	 * Read server side rather than taken from the request, so DoContacts and
	 * DoContactsUids cannot end up filtering differently. A selection that
	 * covered rows the list never showed would delete contacts the user cannot
	 * see.
	 */
	private function contactsHideNoEmail(\Tachyon\Model\Account $oAccount) : bool
	{
		return !!$this->SettingsProvider()->Load($oAccount)->GetConf('ContactsHideNoEmail', false);
	}

	public function DoContacts() : array
	{
		$oAccount = $this->getAccountFromToken();

		$sSearch   = \trim($this->GetActionParam('Search', ''));
		$sCategory = \trim($this->GetActionParam('Category', ''));
		$iOffset   = (int) $this->GetActionParam('Offset', 0);
		$iLimit    = (int) $this->GetActionParam('Limit', 20);
		$iOffset   = 0 > $iOffset ? 0 : $iOffset;
		$iLimit    = 0 > $iLimit ? 20 : $iLimit;

		$iResultCount = 0;
		$mResult = array();

		$oAbp = $this->AddressBookProvider($oAccount);
		if ($oAbp->IsActive()) {
			$iResultCount = 0;
			$mResult = $oAbp->GetContacts($iOffset, $iLimit, $sSearch, $iResultCount, $sCategory,
				$this->contactsHideNoEmail($oAccount));
		}

		return $this->DefaultResponse(array(
			'Offset'   => $iOffset,
			'Limit'    => $iLimit,
			'Count'    => $iResultCount,
			'Search'   => $sSearch,
			'Category' => $sCategory,
			'List'     => $mResult
		));
	}

	/**
	 * Every uid matching the current filter. DoContacts is paged, so selecting
	 * beyond the visible page would otherwise mean walking every page.
	 */
	public function DoContactsUids() : array
	{
		$oAccount = $this->getAccountFromToken();
		$oAbp = $this->AddressBookProvider($oAccount);
		if (!$oAbp || !$oAbp->IsActive()) {
			return $this->FalseResponse();
		}

		return $this->DefaultResponse(array(
			'Uids' => $oAbp->GetContactUids(
				\trim($this->GetActionParam('Search', '')),
				\trim($this->GetActionParam('Category', '')),
				$this->contactsHideNoEmail($oAccount)
			)
		));
	}

	public function DoContactsCategories() : array
	{
		$oAccount = $this->getAccountFromToken();

		$aCategories = [];
		$oAbp = $this->AddressBookProvider($oAccount);
		if ($oAbp->IsActive()) {
			$aCategories = $oAbp->GetCategories();
		}

		return $this->DefaultResponse(['List' => $aCategories]);
	}

	public function DoContactsGroupSuggestions() : array
	{
		$oAccount = $this->getAccountFromToken();
		$sGroup = \trim($this->GetActionParam('Group', ''));

		if (!\strlen($sGroup)) {
			return $this->DefaultResponse([]);
		}

		// The admin's compose limit, not a literal 100. A group larger than
		// that used to expand to its first 100 members with nothing said.
		$iLimit = \max(1, (int) $this->oConfig->Get('contacts', 'compose_recipients_limit', 100));

		$aResult = [];
		$oAbp = $this->AddressBookProvider($oAccount);
		if ($oAbp->IsActive()) {
			$aResult = $oAbp->GetGroup($sGroup, $iLimit);
		}

		// Suggestion drivers are now asked for group names too, so a group that
		// only exists in Nextcloud can be offered here. Without this it would be
		// offered and then expand to nothing, which is worse than not offering it.
		if ($iLimit > \count($aResult)) {
			$aSeen = [];
			foreach ($aResult as $aItem) {
				$aSeen[\mb_strtolower(\trim((string) ($aItem[0] ?? '')))] = true;
			}
			foreach ($this->SuggestionsProvider()->GetGroup($sGroup, $iLimit) as $aItem) {
				$sEmail = \mb_strtolower(\trim((string) ($aItem[0] ?? '')));
				if (\strlen($sEmail) && !isset($aSeen[$sEmail])) {
					$aSeen[$sEmail] = true;
					$aResult[] = $aItem;
					if ($iLimit <= \count($aResult)) {
						break;
					}
				}
			}
		}

		return $this->DefaultResponse($aResult);
	}

	/**
	 * Bulk delete by origin. 'local' spares anything the CardDAV server knows about,
	 * 'all' does not and with read-write sync would delete from the server too, which
	 * is why nothing in the UI sends it yet.
	 */
	public function DoContactsClear() : array
	{
		$oAccount = $this->getAccountFromToken();

		$sScope = (string) $this->GetActionParam('scope', 'local');
		if (!\in_array($sScope, array('local', 'all'))) {
			$sScope = 'local';
		}

		$bResult = false;
		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		if ($oAddressBookProvider && $oAddressBookProvider->IsActive()) {
			$bResult = $oAddressBookProvider->DeleteContactsByScope($sScope);
		}

		return $this->DefaultResponse($bResult);
	}

	public function DoContactsDelete() : array
	{
		$oAccount = $this->getAccountFromToken();
		$aUids = \explode(',', (string) $this->GetActionParam('uids', ''));

		$aFilteredUids = \array_filter(\array_map('intval', $aUids));

		$bResult = false;
		if (\count($aFilteredUids) && $this->AddressBookProvider($oAccount)->IsActive()) {
			$bResult = $this->AddressBookProvider($oAccount)->DeleteContacts($aFilteredUids);
		}

		return $this->DefaultResponse($bResult);
	}

	public function DoContactSave() : array
	{
		$oAccount = $this->getAccountFromToken();

		$bResult = false;

		if ($this->HasActionParam('uid') && $this->HasActionParam('jCard')) {
			$oAddressBookProvider = $this->AddressBookProvider($oAccount);
			if ($oAddressBookProvider && $oAddressBookProvider->IsActive()) {
				$vCard = \Sabre\VObject\Reader::readJson($this->GetActionParam('jCard'));
				if ($vCard && $vCard instanceof \Sabre\VObject\Component\VCard) {
					$vCard->REV = \gmdate('Ymd\\THis\\Z');
					$vCard->PRODID = 'Tachyon-'.APP_VERSION;
					$sUid = \trim($this->GetActionParam('uid'));
					$oContact = $sUid ? $oAddressBookProvider->GetContactByID($sUid) : null;
					if (!$oContact) {
						$oContact = new \Tachyon\Providers\AddressBook\Classes\Contact();
					}
					$oContact->setVCard($vCard);
					$bResult = $oAddressBookProvider->ContactSave($oContact);
				}
			}
		}

		return $this->DefaultResponse(array(
			'ResultID' => $bResult ? $oContact->id : '',
			'Result' => $bResult
		));
	}

	public function UploadContacts(?array $aFile, int $iError) : array
	{
		$oAccount = $this->getAccountFromToken();

		$mResponse = false;

		if ($oAccount && UPLOAD_ERR_OK === $iError && \is_array($aFile)) {
			$sSavedName = 'upload-post-'.\md5($aFile['name'].$aFile['tmp_name']);
			if (!$this->FilesProvider()->MoveUploadedFile($oAccount, $sSavedName, $aFile['tmp_name'])) {
				$iError = \Tachyon\Enumerations\UploadError::ON_SAVING;
			} else {
				\ini_set('auto_detect_line_endings', '1');
				$mData = $this->FilesProvider()->GetFile($oAccount, $sSavedName);
				if ($mData) {
					$sFileStart = \fread($mData, 128);
					\rewind($mData);
					if (false !== $sFileStart) {
						$sFileStart = \trim($sFileStart);
						if (false !== \strpos($sFileStart, 'BEGIN:VCARD')) {
							$mResponse = $this->importContactsFromVcfFile($oAccount, $mData);
						} else if (false !== \strpos($sFileStart, ',') || false !== \strpos($sFileStart, ';')) {
							$mResponse = $this->importContactsFromCsvFile($oAccount, $mData, $sFileStart);
						}
					}
				}

				if (\is_resource($mData)) {
					\fclose($mData);
				}

				unset($mData);
				$this->FilesProvider()->Clear($oAccount, $sSavedName);

				\ini_set('auto_detect_line_endings', '0');
			}
		}

		if (UPLOAD_ERR_OK !== $iError) {
			$iClientError = 0;
			$sError = \Tachyon\Enumerations\UploadError::getUserMessage($iError, $iClientError);
			if (!empty($sError)) {
				return $this->FalseResponse($iClientError, $sError);
			}
		}

		return $this->DefaultResponse($mResponse);
	}

	public function setContactsSyncData(\Tachyon\Model\Account $oAccount, array $aData) : bool
	{
		if (!isset($aData['Mode'])) {
			$aData['Mode'] = empty($aData['Enable']) ? 0 : 1;
		}
//		$oAccount = $this->getAccountFromToken();
		$oMainAccount = $this->getMainAccountFromToken();
		if ($aData['Password']) {
			$aData['Password'] = \Tachyon\Util\Crypt::EncryptToJSON($aData['Password'], $oMainAccount->CryptKey());
		}
		$aData['PasswordHMAC'] = $aData['Password'] ? \hash_hmac('sha1', $aData['Password'], $oMainAccount->CryptKey()) : null;
		return $this->StorageProvider()->Put(
			$oAccount,
			\Tachyon\Providers\Storage\Enumerations\StorageType::CONFIG,
			'contacts_sync',
			\json_encode($aData)
		);
	}

	/**
	 * The sync settings as AppData shows them, without the password. Only the
	 * password needs the CryptKey, so a locked key (sealed with an earlier
	 * password) must not stop the app from loading.
	 */
	protected function contactsSyncSettings(\Tachyon\Model\Account $oAccount) : array
	{
		try {
			$aData = $this->getContactsSyncData($oAccount);
		} catch (ClientException $e) {
			if (\Tachyon\Notifications::CryptKeyError !== $e->getCode()) {
				throw $e;
			}
			$aData = \json_decode((string) $this->StorageProvider()->Get($oAccount,
				\Tachyon\Providers\Storage\Enumerations\StorageType::CONFIG,
				'contacts_sync'
			), true);
			if (\is_array($aData) && !isset($aData['Mode'])) {
				$aData['Mode'] = empty($aData['Enable']) ? 0 : 1;
			}
		}
		$aData = $aData ?: [
			'Mode' => 0,
			'Url' => '',
			'User' => ''
		];
		$aData['Password'] = empty($aData['Password']) ? '' : static::APP_DUMMY;
		unset($aData['PasswordHMAC']);
		return $aData;
	}

	protected function getContactsSyncData(\Tachyon\Model\Account $oAccount) : ?array
	{
//		$oAccount = $this->getAccountFromToken();
		$sData = $this->StorageProvider()->Get($oAccount,
			\Tachyon\Providers\Storage\Enumerations\StorageType::CONFIG,
			'contacts_sync'
		);
		if (!empty($sData)) {
			$aData = \json_decode($sData, true);
			if ($aData) {
				if ($aData['Password']) {
					$oMainAccount = $this->getMainAccountFromToken();
					// Verify oAccount password hasn't changed so that Password can be decrypted
					if ($aData['PasswordHMAC'] !== \hash_hmac('sha1', $aData['Password'], $oMainAccount->CryptKey())) {
						// Failed
						$aData['Password'] = null;
					} else {
						// Success
						$aData['Password'] = \Tachyon\Util\Crypt::DecryptFromJSON(
							$aData['Password'],
							$oMainAccount->CryptKey()
						);
					}
				}
				if (!isset($aData['Mode'])) {
					$aData['Mode'] = empty($aData['Enable']) ? 0 : 1;
				}
				return $aData;
			}

			return \Tachyon\Util\Upgrade::ConvertInsecureContactsSync($this, $oAccount);
		}
		return null;
	}

	public function RawContactsVcf() : bool
	{
		$oAccount = $this->getAccountFromToken();

		\header('Content-Type: text/x-vcard; charset=UTF-8');
		\header('Content-Disposition: attachment; filename="contacts.vcf"');
		\header('Accept-Ranges: none');
		\header('Content-Transfer-Encoding: binary');

		$this->Http()->ServerNoCache();

		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		return $oAddressBookProvider->IsActive() ?
			$oAddressBookProvider->Export('vcf') : false;
	}

	public function RawContactsCsv() : bool
	{
		$oAccount = $this->getAccountFromToken();

		\header('Content-Type: text/csv; charset=UTF-8');
		\header('Content-Disposition: attachment; filename="contacts.csv"');
		\header('Accept-Ranges: none');
		\header('Content-Transfer-Encoding: binary');

		$this->Http()->ServerNoCache();

		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		return $oAddressBookProvider->IsActive() ?
			$oAddressBookProvider->Export('csv') : false;
	}

	private function importContactsFromVcfFile(\Tachyon\Model\Account $oAccount, /*resource*/ $rFile): int
	{
		$iCount = 0;
		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		if (\is_resource($rFile) && $oAddressBookProvider && $oAddressBookProvider->IsActive()) {
			try
			{
				$this->logWrite('Import contacts from vcf');
				foreach (\Tachyon\Providers\AddressBook\Utils::VcfStreamToContacts($rFile) as $oContact) {
					if ($oAddressBookProvider->ContactSave($oContact)) {
						++$iCount;
					}
				}
			}
			catch (\Throwable $oExc)
			{
				$this->logException($oExc);
			}
		}
		return $iCount;
	}

	private function importContactsFromCsvFile(\Tachyon\Model\Account $oAccount, /*resource*/ $rFile, string $sFileStart): int
	{
		$iCount = 0;
		$oAddressBookProvider = $this->AddressBookProvider($oAccount);
		if (\is_resource($rFile) && $oAddressBookProvider && $oAddressBookProvider->IsActive()) {
			try
			{
				$this->logWrite('Import contacts from csv');
				$sDelimiter = ((int)\strpos($sFileStart, ',') > (int)\strpos($sFileStart, ';')) ? ',' : ';';
				foreach (\Tachyon\Providers\AddressBook\Utils::CsvStreamToContacts($rFile, $sDelimiter) as $oContact) {
					if ($oAddressBookProvider->ContactSave($oContact)) {
						++$iCount;
					}
				}
			}
			catch (\Throwable $oExc)
			{
				$this->logException($oExc);
			}
		}
		return $iCount;
	}

}
