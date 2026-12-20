<?php

namespace Tachyon\Actions;

use Tachyon\Util\SMime\OpenSSL;
use Tachyon\Util\SMime\Certificate;
use MailSo\Imap\Enumerations\FetchType;

trait SMime
{
	private $SMIME = null;

	/**
	 * A part id from the client goes into an IMAP FETCH section, BODY.PEEK[...],
	 * as is. Accept only a section number (1, 1.2.3) or TEXT, so the value cannot
	 * close the bracket or the line and add commands of its own.
	 */
	private function smimePartIdParam(string $sKey) : string
	{
		$sPartId = \trim((string) $this->GetActionParam($sKey, ''));
		if ('' !== $sPartId && !\preg_match('/^(TEXT|[1-9][0-9]*(\.[1-9][0-9]*)*)$/D', $sPartId)) {
			throw new \Tachyon\Exceptions\ClientException(\Tachyon\Notifications::InvalidInputArgument);
		}
		return $sPartId;
	}
	public function SMIME() : OpenSSL
	{
		if (!$this->SMIME) {
			$oAccount = $this->getMainAccountFromToken();
			if (!$oAccount) {
				return null;
			}

			$homedir = \rtrim($this->StorageProvider()->GenerateFilePath(
				$oAccount,
				\Tachyon\Providers\Storage\Enumerations\StorageType::ROOT
			), '/') . '/.smime';

			\MailSo\Base\Utils::mkdir($homedir);
			if (!\is_writable($homedir)) {
				throw new \Exception("smime homedir '{$homedir}' not writable");
			}

			$this->SMIME = new OpenSSL($homedir);
			$this->SMIME->setCaInfo([
				\trim($this->Config()->Get('ssl', 'cafile', '')),
				\trim($this->Config()->Get('ssl', 'capath', ''))
			]);
		}
		return $this->SMIME;
	}

	public function DoGetSMimeCertificate() : array
	{
		$result = [
			'key' => '',
			'pkey' => '',
			'cert' => ''
		];
		return $this->DefaultResponse(\array_values(\array_unique($result)));
	}

	// Like DoGnupgGetKeys
	public function DoSMimeGetCertificates() : array
	{
		return $this->DefaultResponse(
			$this->SMIME()->certificates()
		);
	}

	/**
	 * Can be used by Identity
	 */
	public function DoSMimeCreateCertificate() : array
	{
		$oAccount = $this->getAccountFromToken();

		$oPassphrase = new \Tachyon\Util\SensitiveString($this->GetActionParam('passphrase', ''));

		$cert = new Certificate();
		$cert->distinguishedName['commonName'] = $this->GetActionParam('name', '') ?: $oAccount->Name();
		$cert->distinguishedName['emailAddress'] = $this->GetActionParam('email', '') ?: $oAccount->Email();
		$result = $cert->createSelfSigned($oPassphrase, $this->GetActionParam('privateKey', ''));
		return $this->DefaultResponse($result ?: false);
	}

	public function DoSMimeExportPrivateKey() : array
	{
		$SMIME = $this->SMIME();
		$SMIME->setPrivateKey(
			$this->GetActionParam('privateKey'),
			new \Tachyon\Util\SensitiveString($this->GetActionParam('oldPassphrase', ''))
		);
		$result = $SMIME->exportPrivateKey(
			new \Tachyon\Util\SensitiveString($this->GetActionParam('newPassphrase', ''))
		);

		return $this->DefaultResponse($result);
	}

	public function DoSMimeDecryptMessage() : array
	{
		$sFolderName = $this->GetActionParam('folder', '');
		$iUid = (int) $this->GetActionParam('uid', 0);
		$sPartId = $this->smimePartIdParam('partId');
		$sCertificate = $this->GetActionParam('certificate', '');
		$sPrivateKey = $this->GetActionParam('privateKey', '');
		$oPassphrase = new \Tachyon\Util\SensitiveString($this->GetActionParam('passphrase', ''));

		$this->initMailClientConnection();
		$oImapClient = $this->ImapClient();
		$oImapClient->FolderExamine($sFolderName);

		// openssl needs the MIME headers in front of the body, and where they live
		// depends on the message. For a part inside a multipart they are the part's
		// own; for a message that is nothing but the encrypted blob there is no part
		// header at all and the Content-Type is the message's.
		$aFetch = array(
			FetchType::BODY_PEEK.'['.$sPartId.']',
			// An empty section specification refers to the entire message, including the header.
			// But Dovecot does not return it with BODY.PEEK[1], so we also use BODY.PEEK[1.MIME].
			FetchType::BODY_HEADER_PEEK
		);
		if ('TEXT' !== $sPartId) {
			$aFetch[] = FetchType::BODY_PEEK.'['.$sPartId.'.MIME]';
		}
		$oFetchResponse = $oImapClient->Fetch($aFetch, $iUid, true)[0];

		$sHeaders = 'TEXT' === $sPartId
			? ''
			: (string) $oFetchResponse->GetFetchValue(FetchType::BODY.'['.$sPartId.'.MIME]');
		if (!\strlen(\trim($sHeaders))) {
			// Exchange answers BODY[1.MIME] with NIL when the message is not
			// multipart, which is correct of it: a single part message has no part
			// level header to give. Without this the body went to openssl as a bare
			// base64 blob and was refused, with nothing anywhere saying why.
			$sHeaders = (string) $oFetchResponse->GetFetchValue(FetchType::BODY_HEADER);
		}
		$sBody = $sHeaders . $oFetchResponse->GetFetchValue(FetchType::BODY.'['.$sPartId.']');

		$SMIME = $this->SMIME();
		$SMIME->setCertificate($sCertificate);
		$SMIME->setPrivateKey($sPrivateKey, $oPassphrase);
		$result = $SMIME->decrypt($sBody);
		if ($result) {
			$result = ['data' => $result];
			if (\str_contains($result['data'], 'multipart/signed')
			  || \preg_match('/smime-type=["\']?signed-data/', $result['data'])
			) {
				$signed = $SMIME->verify($result['data'], null, true);
				$result['signed'] = [
					'success' => !empty($signed['success']),
					'trust' => $signed['trust'] ?? '',
					'signers' => $signed['signers'] ?? []
				];
				if (!empty($signed['body'])) {
					$result['data'] = $signed['body'];
				}
			}
			// Base64 for the trip home. What comes out of openssl is a MIME entity
			// of raw bytes in whatever charset each part declares, and the JSON
			// response is encoded with JSON_INVALID_UTF8_SUBSTITUTE (Utils::jsonEncode),
			// which turns every byte that is not valid UTF-8 into U+FFFD. A
			// windows-1252 part from Outlook or Thunderbird loses its non-breaking
			// spaces that way, and nothing downstream can get them back. The client
			// decodes this and its MIME parser applies the declared charset itself.
			$result['data'] = \base64_encode($result['data']);
		}

		return $this->DefaultResponse($result ?: false);
	}

	public function DoSMimeVerifyMessage() : array
	{
		$sBody = $this->GetActionParam('bodyPart', '');
		$sPartId = $this->smimePartIdParam('partId');
		$bDetached = !empty($this->GetActionParam('detached', 0));
		if (!$sBody && $sPartId) {
			$iUid = (int) $this->GetActionParam('uid', 0);
//			$sMicAlg = $this->GetActionParam('micAlg', '');
			$this->initMailClientConnection();
			$oImapClient = $this->ImapClient();
			$oImapClient->FolderExamine($this->GetActionParam('folder', ''));
			$sBody = $oImapClient->FetchMessagePart($iUid, $sPartId);
		}

		$result = $this->SMIME()->verify($sBody, null, !$bDetached);

		// Import the certificates automatically
		$sBody = $this->GetActionParam('sigPart', '');
		$sPartId = $this->smimePartIdParam('sigPartId') ?: $sPartId;
		if (!$sBody && $sPartId && $oImapClient) {
			$sBody = $oImapClient->Fetch(
				[FetchType::BODY_PEEK.'['.$sPartId.']'],
				$iUid,
				true
			)[0]->GetFetchValue(FetchType::BODY.'['.$sPartId.']');
		}
		if ($sBody) {
			$sBody = \trim($sBody);
			$certificates = [];
			\openssl_pkcs7_read(
				"-----BEGIN PKCS7-----\n\n{$sBody}\n-----END PKCS7-----",
				$certificates
			) || $this->logWrite("openssl_pkcs7_read: " . \openssl_error_string(), \LOG_ERR, 'OpenSSL');
			foreach ($certificates as $certificate) {
				$this->SMIME()->storeCertificate($certificate);
			}
		}

		if (!empty($result['body'])) {
			// Same reason as the decrypt path above: raw MIME cannot survive the
			// JSON response intact.
			$result['body'] = \base64_encode($result['body']);
		}

		return $this->DefaultResponse($result);
	}

	public function DoSMimeImportCertificate() : array
	{
		return $this->DefaultResponse(
			$this->SMIME()->storeCertificate(
				$this->GetActionParam('pem', '')
			)
		);
	}

	public function DoSMimeImportCertificatesFromMessage() : array
	{
/*
		$sBody = $this->GetActionParam('sigPart', '');
		if (!$sBody) {
			$sPartId = $this->GetActionParam('sigPartId', '') ?: $this->GetActionParam('partId', '');
			$this->initMailClientConnection();
			$oImapClient = $this->ImapClient();
			$oImapClient->FolderExamine($this->GetActionParam('folder', ''));
			$sBody = $oImapClient->Fetch([
				FetchType::BODY_PEEK.'['.$sPartId.']'
			], (int) $this->GetActionParam('uid', 0), true)[0]
			->GetFetchValue(FetchType::BODY.'['.$sPartId.']');
		}
		$sBody = \trim($sBody);
		$certificates = [];
		\openssl_pkcs7_read(
			"-----BEGIN PKCS7-----\n\n{$sBody}\n-----END PKCS7-----",
			$certificates
		);

		foreach ($certificates as $certificate) {
			$this->SMIME()->storeCertificate($certificate);
		}

		return $this->DefaultResponse($certificates);
*/
	}
}
