<?php

class ProxyAuthPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME     = 'Proxy Auth',
		AUTHOR   = 'Philipp',
		URL      = 'https://www.mundhenk.org/',
		VERSION  = '0.6',
		RELEASE  = '2026-12-09',
		REQUIRED = '2.36.1',
		CATEGORY = 'Login',
		LICENSE  = 'MIT',
		DESCRIPTION = 'Uses HTTP Remote-User and (Dovecot) master user for login';

	public function Init() : void
	{
		$this->addJs('js/auto-login.js');
		$this->addPartHook('ProxyAuth', 'ServiceProxyAuth');
		$this->addPartHook('UserHeaderSet', 'ServiceUserHeaderSet');
		$this->addHook('login.credentials', 'MapEmailAddress');
	}

	public function MapEmailAddress(string &$sEmail, string &$sImapUser, string &$sPassword, string &$sSmtpUser)
	{
		$oActions = \Tachyon\Api::Actions();
		$oLogger = $oActions->Logger();
		$sPrefix = "ProxyAuth";
		$sLevel = LOG_DEBUG;
		$sMsg = "sEmail= " . $sEmail;
		$oLogger->Write($sMsg, $sLevel, $sPrefix);

		$sMasterUser = \trim($this->Config()->getDecrypted('plugin', 'master_user', ''));
		$sMasterSeparator = \trim($this->Config()->getDecrypted('plugin', 'master_separator', ''));

		/* remove superuser from email for proper UI */
		if (static::$login) {
			$sEmail = str_replace($sMasterUser, "", $sEmail);
			$sEmail = str_replace($sMasterSeparator, "", $sEmail);
		}
	}

	private static bool $login = false;
	public function ServiceProxyAuth() : bool
	{
		$oActions = \Tachyon\Api::Actions();

		$oException = null;
		$oAccount = null;

		$oLogger = $oActions->Logger();
		$sLevel = LOG_DEBUG;
		$sPrefix = "ProxyAuth";

		$sMasterUser = \trim($this->Config()->getDecrypted('plugin', 'master_user', ''));
		$sMasterSeparator = \trim($this->Config()->getDecrypted('plugin', 'master_separator', ''));

		$sRemoteUser = $this->proxyUser();
		$sMsg = "Remote User: " . $sRemoteUser;
		$oLogger->Write($sMsg, $sLevel, $sPrefix);

		if (\strlen($sRemoteUser)) {
			/* create master user login from remote user header and settings */
			$sEmail = $sRemoteUser . $sMasterSeparator . $sMasterUser;
			$sPassword =  new \Tachyon\Util\SensitiveString(\trim($this->Config()->getDecrypted('plugin', 'master_password', '')));

			try
			{
				static::$login = true;
				$oAccount = $oActions->LoginProcess($sEmail, $sPassword);
			}
			catch (\Throwable $oException)
			{
				$oLogger = $oActions->Logger();
				$oLogger && $oLogger->WriteException($oException);
			}

			\MailSo\Base\Http::Location('./');
			return true;
		}

		\MailSo\Base\Http::Location('./');
		return true;
	}

	public function ServiceUserHeaderSet() : bool
	{
		$oActions = \Tachyon\Api::Actions();

		$oLogger = $oActions->Logger();
		$sLevel = LOG_DEBUG;
		$sPrefix = "ProxyAuth";

		$sRemoteUser = $this->proxyUser();
		$sMsg = "Remote User: " . $sRemoteUser;
		$oLogger->Write($sMsg, $sLevel, $sPrefix);

		if (\strlen($sRemoteUser)) {
			\MailSo\Base\Http::StatusHeader('200');
		} else {
			\MailSo\Base\Http::StatusHeader('401');
		}
		return true;
	}

	/**
	 * The user name the authenticating proxy put in the header, or '' when the
	 * request may not log in that way. With check_proxy on (the default) the
	 * request has to come from a proxy_ip address. That is the connecting
	 * address, REMOTE_ADDR: X-Forwarded-For and Client-IP are whatever the
	 * client wrote in them.
	 */
	private function proxyUser() : string
	{
		$oConfig = $this->Config();
		$sHeaderName = \trim((string) $oConfig->getDecrypted('plugin', 'header_name', '')) ?: 'Remote-User';
		$sUser = \trim(\MailSo\Base\Http::GetHeader($sHeaderName));
		if (!\strlen($sUser)) {
			return '';
		}
		if ((bool) $oConfig->Get('plugin', 'check_proxy', true)) {
			// An IPv4 proxy on a dual-stack socket shows up as ::ffff:a.b.c.d
			$sRemoteAddr = \preg_replace('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', '$1',
				(string) \MailSo\Base\Http::GetServer('REMOTE_ADDR', ''));
			$sProxyIps = (string) $oConfig->getDecrypted('plugin', 'proxy_ip', '');
			if (!\MailSo\Base\Http::IpInList($sRemoteAddr, $sProxyIps)) {
				\error_log("Tachyon proxy-auth: refused the {$sHeaderName} header from {$sRemoteAddr}, not in proxy_ip");
				return '';
			}
		}
		return $sUser;
	}

	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('master_separator')
				->SetLabel('Master User separator')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Sets the master user separator (format: <username><separator><master username>)')
				->SetDefaultValue('*')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('master_user')
				->SetLabel('Master User')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Username of master user')
				->SetDefaultValue('admin')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('master_password')
				->SetLabel('Master Password')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Password for master user')
				->SetDefaultValue('adminpassword')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('header_name')
				->SetLabel('Header Name')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Name of header containing username')
				->SetDefaultValue('Remote-User')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('check_proxy')
				->SetLabel('Check Proxy')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::BOOL)
				->SetDescription('Accept the user header only from the Proxy IPNet addresses. Turn this off only when nothing but the proxy can reach Tachyon')
				->SetDefaultValue(true),
			\Tachyon\Plugins\Property::NewInstance('proxy_ip')
				->SetLabel('Proxy IPNet')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Addresses or CIDR ranges (IPv4 or IPv6) of the proxy, separated by spaces or commas: the address connecting to Tachyon, not X-Forwarded-For')
				->SetDefaultValue('10.1.0.0/24')
				->SetEncrypted(),
			\Tachyon\Plugins\Property::NewInstance('auto_login')
				->SetAllowedInJs(true)
				->SetLabel('Activate automatic login')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::BOOL)
				->SetDescription('Activates automatic login, if User Header is set (note: Use custom_logout_link to enable logout, see plugin README)')
				->SetDefaultValue(true)
		);
	}
}
