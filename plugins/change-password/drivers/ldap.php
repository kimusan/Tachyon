<?php

use Tachyon\Util\SensitiveString;

class ChangePasswordDriverLDAP
{
	const
		NAME        = 'LDAP',
		DESCRIPTION = 'Change passwords in LDAP.';

	private
		$sLdapUri = 'ldap://localhost:389',
		$bUseStartTLS = True,
		$sUserDnFormat = '',
		$sPasswordField = 'userPassword',
		$sPasswordEncType = 'SHA';

	/**
	 * @var \MailSo\Log\Logger
	 */
	private $oLogger = null;

	function __construct(\Tachyon\Config\Plugin $oConfig, \MailSo\Log\Logger $oLogger)
	{
		$this->oLogger = $oLogger;
		$this->sLdapUri = \trim($oConfig->Get('plugin', 'ldap_uri', ''));
		$this->bUseStartTLS = (bool) \trim($oConfig->Get('plugin', 'ldap_use_start_tls', ''));
		$this->sUserDnFormat = \trim($oConfig->Get('plugin', 'ldap_user_dn_format', ''));
		$this->sPasswordField = \trim($oConfig->Get('plugin', 'ldap_password_field', ''));
		$this->sPasswordEncType = \trim($oConfig->Get('plugin', 'ldap_password_enc_type', ''));
	}

	public static function isSupported() : bool
	{
		// 'The LDAP PHP extension must be installed to use this plugin';
		return \function_exists('ldap_connect');
	}

	public static function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('ldap_uri')->SetLabel('LDAP URI')
				->SetDefaultValue('ldap://localhost:389')
				->SetDescription('LDAP server URI(s), space separated'),
			\Tachyon\Plugins\Property::NewInstance('ldap_use_start_tls')->SetLabel('Use StartTLS')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::BOOL)
				->SetDefaultValue(True),
			\Tachyon\Plugins\Property::NewInstance('ldap_user_dn_format')->SetLabel('User DN format')
				->SetDescription('LDAP user dn format. Supported tokens: {email}, {email:user}, {email:domain}, {login}, {domain}, {domain:dc}, {imap:login}, {imap:host}, {imap:port}, {gecos}')
				->SetDefaultValue('uid={imap:login},ou=Users,{domain:dc}'),
			\Tachyon\Plugins\Property::NewInstance('ldap_password_field')->SetLabel('Password field')
				->SetDefaultValue('userPassword'),
			\Tachyon\Plugins\Property::NewInstance('ldap_password_enc_type')->SetLabel('Encryption type')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::SELECTION)
				->SetDefaultValue(array('SHA', 'SSHA', 'MD5', 'Crypt', 'Clear'))
				->SetDescription('In what way do you want the passwords to be encrypted?')
		);
	}

	/**
	 * The user's DN from the configured format. The values are escaped for a
	 * DN: a login or address with a comma, plus sign or equals sign in it
	 * named another entry than the user's own.
	 */
	public function userDn(\Tachyon\Model\Account $oAccount) : string
	{
		$fEscape = fn ($v) => \ldap_escape((string) $v, '', \LDAP_ESCAPE_DN);
		$sDomain = \MailSo\Base\Utils::getEmailAddressDomain($oAccount->Email());
		$mGecos = \function_exists('posix_getpwnam') ? \posix_getpwnam($oAccount->IncLogin()) : '';
		return \strtr($this->sUserDnFormat, array(
			'{domain}' => $fEscape($sDomain),
			'{domain:dc}' => 'dc='.\implode(',dc=', \array_map($fEscape, \explode('.', $sDomain))),
			'{email}' => $fEscape($oAccount->Email()),
			'{email:user}' => $fEscape(\MailSo\Base\Utils::getEmailAddressLocalPart($oAccount->Email())),
			'{email:domain}' => $fEscape($sDomain),
			'{login}' => $fEscape($oAccount->IncLogin()),
			'{imap:login}' => $fEscape($oAccount->IncLogin()),
			'{imap:host}' => $fEscape($oAccount->Domain()->ImapSettings()->host),
			'{imap:port}' => $fEscape($oAccount->Domain()->ImapSettings()->port),
			'{gecos}' => $fEscape(\is_array($mGecos) ? ($mGecos['gecos'] ?? '') : '')
		));
	}

	public function ChangePassword(\Tachyon\Model\Account $oAccount, SensitiveString $oPrevPassword, SensitiveString $oNewPassword) : bool
	{
		$sUserDn = $this->userDn($oAccount);

		$oCon = \ldap_connect($this->sLdapUri);
		if (!$oCon) {
			return false;
		}

		if (!\ldap_set_option($oCon, LDAP_OPT_PROTOCOL_VERSION, 3)) {
			$this->oLogger->Write(
				'Failed to set LDAP Protocol version to 3, TLS not supported.',
				\LOG_WARNING,
				'LDAP'
			);
		}

		if ($this->bUseStartTLS && !@\ldap_start_tls($oCon))
		{
			throw new \Exception('ldap_start_tls error '.\ldap_errno($oCon).': '.\ldap_error($oCon));
		}

		if (!\ldap_bind($oCon, $sUserDn, $oPrevPassword)) {
			throw new \Exception('ldap_bind error '.\ldap_errno($oCon).': '.\ldap_error($oCon));
		}

		$sSshaSalt = '';
		$sPrefix = '{'.\strtoupper($this->sPasswordEncType).'}';
		$sEncodedNewPassword = $oNewPassword;
		switch ($sPrefix)
		{
			case '{SSHA}':
				$sSshaSalt = $this->getSalt(4);
			case '{SHA}':
				$sEncodedNewPassword = $sPrefix.\base64_encode(\hash('sha1', $oNewPassword.$sSshaSalt, true).$sSshaSalt);
				break;
			case '{MD5}':
				$sEncodedNewPassword = $sPrefix.\base64_encode(\md5($oNewPassword, true));
				break;
			case '{CRYPT}':
				$sEncodedNewPassword = $sPrefix.\crypt($oNewPassword, $this->getSalt(2));
				break;
		}

		$aEntry = array();
		$aEntry[$this->sPasswordField] = $sEncodedNewPassword;

		if (!\ldap_mod_replace($oCon, $sUserDn, $aEntry)) {
			throw new \Exception('ldap_mod_replace error '.\ldap_errno($oCon).': '.\ldap_error($oCon));
		}

		return true;
	}

	private function getSalt(int $iLength) : string
	{
		// crypt() salts are [./0-9A-Za-z]: base64 without its +
		return \substr(\str_replace('+', '.', \base64_encode(\random_bytes($iLength))), 0, $iLength);
	}
}
