<?php
/**
 * https://datatracker.ietf.org/doc/draft-bucksch-autoconfig/
 */

use MailSo\Net\Enumerations\ConnectionSecurityType;

class LoginAutoconfigPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME     = 'Login Autoconfig',
		AUTHOR   = 'Tachyon',
		URL      = 'https://github.com/kimusan/Tachyon',
		VERSION  = '1.2',
		RELEASE  = '2026-12-09',
		REQUIRED = '2.35.3',
		CATEGORY = 'Login',
		LICENSE  = 'MIT',
		DESCRIPTION = 'Tries to login using the domain autoconfig';

	// The domain configuration this request made, until a login with it works
	private string $sNewDomain = '';

	public function Init() : void
	{
		$this->addHook('login.credentials.step-1', 'detect');
		$this->addHook('imap.after-login', 'loggedIn');
	}

	/**
	 * For an address on a domain the admin listed that has no configuration
	 * yet, look up its mail servers and set the domain up. This runs before
	 * any password is checked, for whatever address is typed on the login
	 * form, so only listed domains are looked up, only public servers are
	 * contacted and accepted (Autoconfig::discover()), and the configuration
	 * is removed again at the end of the request unless a login with it worked.
	 */
	public function detect(string $sEmail) : void
	{
		if (\str_contains($sEmail, '@')) {
			$sDomain = \strtolower(\MailSo\Base\Utils::getEmailAddressDomain($sEmail));
			if (!$this->allowed($sDomain)) {
				return;
			}
			$oProvider = $this->Manager()->Actions()->DomainProvider();
			// A disabled domain is configured too: never write over or remove it
			$oDomain = $oProvider->Load($sDomain, false, false);
			if (!$oDomain) {
				$result = \Tachyon\Providers\Domain\Autoconfig::discover($sEmail, true);
				if ($result) {
					// array_filter() in discover() keeps keys, so the IMAP server
					// is not always [0]
					$result['incomingServer'] = \array_values((array) ($result['incomingServer'] ?? []));
					$result['outgoingServer'] = \array_values((array) ($result['outgoingServer'] ?? []));
				}
				if ($result && $result['incomingServer'] && $result['outgoingServer']) {
					$typeIMAP = ConnectionSecurityType::AUTO_DETECT;
					if ('STARTTLS' === $result['incomingServer'][0]['socketType']) {
						$typeIMAP = ConnectionSecurityType::STARTTLS;
					} else if ('SSL' === $result['incomingServer'][0]['socketType']) {
						$typeIMAP = ConnectionSecurityType::SSL;
					}
					$typeSMTP = ConnectionSecurityType::AUTO_DETECT;
					if ('STARTTLS' === $result['outgoingServer'][0]['socketType']) {
						$typeSMTP = ConnectionSecurityType::STARTTLS;
					} else if ('SSL' === $result['outgoingServer'][0]['socketType']) {
						$typeSMTP = ConnectionSecurityType::SSL;
					}
					$oDomain = \Tachyon\Model\Domain::fromArray($sDomain, [
						'IMAP' => [
							'host' => $result['incomingServer'][0]['hostname'],
							'port' => $result['incomingServer'][0]['port'],
							'type' => $typeIMAP,
							'shortLogin' => '%EMAILADDRESS%' !== $result['incomingServer'][0]['username'],
//							'ssl' => []
						],
						'SMTP' => [
							'host' => $result['outgoingServer'][0]['hostname'],
							'port' => $result['outgoingServer'][0]['port'],
							'type' => $typeSMTP,
							'shortLogin' => '%EMAILADDRESS%' !== $result['outgoingServer'][0]['username'],
//							'useAuth' => !empty($result['authentication']),
						],
						'Sieve' => [
							'host' => $result['incomingServer'][0]['hostname'],
							'port' => $result['incomingServer'][0]['port'],
							'type' => $typeIMAP,
							'shortLogin' => '%EMAILADDRESS%' !== $result['incomingServer'][0]['username'],
							'enabled' => false
						],
						'whiteList' => ''
					]);
					if ($oDomain && $oProvider->Save($oDomain)) {
						$this->sNewDomain = $sDomain;
						\register_shutdown_function(function () use ($oProvider, $sDomain) {
							if ($this->sNewDomain === $sDomain) {
								$oProvider->Delete($sDomain);
								\Tachyon\Util\Log::notice('Autoconfig', "Domain setup for '{$sDomain}' removed: no login with it worked");
							}
						});
					}
				}
			}
		}
	}

	public function loggedIn(\Tachyon\Model\Account $oAccount, $oClient, bool $bResult, $oSettings = null) : void
	{
		$oDomain = $oAccount->Domain();
		if ($bResult && $this->sNewDomain && $oDomain && \strtolower($oDomain->Name()) === $this->sNewDomain) {
			\Tachyon\Util\Log::notice('Autoconfig', "Domain setup for '{$this->sNewDomain}' is created and active");
			$this->sNewDomain = '';
		}
	}

	/**
	 * Whether $sDomain matches one of the domains setting's patterns
	 * (example.com, *.example.org, or * for any).
	 */
	private function allowed(string $sDomain) : bool
	{
		$sList = \strtolower((string) $this->Config()->Get('plugin', 'domains', ''));
		foreach (\preg_split('/[\s,;]+/', $sList, -1, PREG_SPLIT_NO_EMPTY) as $sPattern) {
			if (\fnmatch($sPattern, $sDomain)) {
				return true;
			}
		}
		return false;
	}

	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('domains')
				->SetLabel('Domains')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Domains to look up when someone logs in with an address that has no domain configuration yet: one per line, wildcards allowed (example.com, *.example.org). Empty: no lookups. "*" looks up any domain typed on the login form, so anyone who runs a mail server can then log in here')
				->SetDefaultValue('')
		);
	}

}
