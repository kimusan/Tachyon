<?php

class LoginOverridePlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME = 'Login Override',
		VERSION = '2.5',
		RELEASE = '2026-12-10',
		REQUIRED = '2.36.1',
		CATEGORY = 'Filters',
		DESCRIPTION = 'Override IMAP/SMTP login credentials for specific users.';

	public function Init() : void
	{
		$this->addHook('login.credentials', 'MapEmailAddress');
		$this->addHook('imap.before-login', 'MapImapCredentials');
		$this->addHook('smtp.before-login', 'MapSmtpCredentials');
	}

	public function MapEmailAddress(string &$sEmail, string &$sImapUser, string &$sPassword, string &$sSmtpUser)
	{
		// Stored encrypted (SetEncrypted() below); read as it was stored, or the
		// lines compare against ciphertext and never match
		$sMapping = \trim((string) $this->Config()->getDecrypted('plugin', 'email_mapping', ''));
		if (!empty($sMapping)) {
			$aList = \preg_split('/\\R/', $sMapping);
			foreach ($aList as $sLine) {
				$aData = \explode(':', $sLine, 2);
				if (!empty($aData[1]) && $sEmail === \trim($aData[0])) {
					$sEmail = \trim($aData[1]);
					break;
				}
			}
		}
	}

	public function MapImapCredentials(\Tachyon\Model\Account $oAccount, \MailSo\Imap\ImapClient $oSmtpClient, \MailSo\Imap\Settings $oSettings)
	{
		// The IMAP login is what checks the password typed at login: never replace it
		static::MapCredentials($oAccount->Email(), $oSettings, $this->Config()->getDecrypted('plugin', 'imap_mapping', ''), false);
	}

	public function MapSmtpCredentials(\Tachyon\Model\Account $oAccount, \MailSo\Smtp\SmtpClient $oSmtpClient, \MailSo\Smtp\Settings $oSettings)
	{
		static::MapCredentials($oAccount->Email(), $oSettings, $this->Config()->getDecrypted('plugin', 'smtp_mapping', ''), true);
	}

	private static function MapCredentials(string $sEmail, \MailSo\Net\ConnectSettings $oSettings, string $sMapping, bool $bPassword)
	{
		$aList = \preg_split('/\\R/', \trim($sMapping));
		foreach ($aList as $line) {
			$line = \explode(':', $line, 3);
			if (!empty($line[0]) && $line[0] === $sEmail) {
				if (!empty($line[1])) {
					$oSettings->username = $line[1];
				}
				if (!empty($line[2])) {
					if ($bPassword) {
						$oSettings->passphrase = $line[2];
					} else {
						\Tachyon\Util\Log::warning('login-override', "IMAP mapping for {$sEmail}: password ignored, the one typed at login is used");
					}
				}
				break;
			}
		}
	}

	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('email_mapping')
				->SetLabel('Email mapping')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Changes email address as login@example.com:email@example.com')
				->SetDefaultValue('john-user1@example.com:john.doe@example.com')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('imap_mapping')
				->SetLabel('IMAP mapping')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Each line as email:loginname. A password after another colon is ignored: the password typed at login is used, so the IMAP server still checks it')
				->SetDefaultValue('user@example.com:user1')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('smtp_mapping')
				->SetLabel('SMTP mapping')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Each line as email:loginname:password, loginname or password may be empty to use default')
				->SetDefaultValue('user@example.com:user1:password1')
				->SetEncrypted()
		);
	}
}
