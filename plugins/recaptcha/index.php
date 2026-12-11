<?php

class RecaptchaPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME     = 'reCaptcha',
		AUTHOR   = 'Tachyon',
		URL      = 'https://github.com/kimusan/Tachyon',
		VERSION  = '2.17',
		RELEASE  = '2026-12-11',
		REQUIRED = '2.35.3',
		CATEGORY = 'General',
		LICENSE  = 'MIT',
		DESCRIPTION = 'A CAPTCHA (v2) is a program that can generate and grade tests that humans can pass but current computer programs cannot. For example, humans can read distorted text as the one shown below, but current computer programs can\'t. More info at https://developers.google.com/recaptcha. Only the login form asks for it: logins through login-external, login-http or SSO show no captcha.';

	/**
	 * @return void
	 */
	public function Init() : void
	{
		$this->UseLangs(true);

		$this->addJs('js/recaptcha.js');

		$this->addHook('json.before-login', 'BeforeLogin');
		$this->addHook('json.after-login', 'AfterLogin');
		$this->addHook('main.content-security-policy', 'ContentSecurityPolicy');
	}

	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('public_key')->SetLabel('Site key')
				->SetAllowedInJs(true)
				->SetDefaultValue(''),
			\Tachyon\Plugins\Property::NewInstance('private_key')->SetLabel('Secret key')
				->SetDefaultValue(''),
			\Tachyon\Plugins\Property::NewInstance('theme')->SetLabel('Theme')
				->SetAllowedInJs(true)
				->SetType(\Tachyon\Enumerations\PluginPropertyType::SELECTION)
				->SetDefaultValue(array('light', 'dark')),
			\Tachyon\Plugins\Property::NewInstance('error_limit')->SetLabel('Limit')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::SELECTION)
				->SetDefaultValue(array('0', 1, 2, 3, 4, 5))
				->SetDescription('Failed logins from one browser or client address before the captcha is shown; 0 = always')
		);
	}

	protected function cacher() : ?\MailSo\Cache\CacheClient
	{
		$oCacher = $this->Manager()->Actions()->Cacher();
		return $oCacher && $oCacher->IsInited() ? $oCacher : null;
	}

	protected function connectionToken() : string
	{
		return \Tachyon\Utils::GetConnectionToken();
	}

	protected function clientIp() : string
	{
		$oActions = $this->Manager()->Actions();
		// ClientIp() (labs.http_trusted_proxies) since Tachyon 4.8.1
		return \method_exists($oActions, 'ClientIp') ? $oActions->ClientIp() : $oActions->Http()->GetClientIp();
	}

	/**
	 * Failed logins are counted per browser and per client address: a client
	 * that drops its cookies gets a new browser token for every try.
	 */
	private function cacherKeys() : array
	{
		return array(
			'CaptchaNew/Login/' . $this->connectionToken(),
			'CaptchaNew/LoginIp/' . \sha1(\APP_SALT . $this->clientIp())
		);
	}

	private function failures() : int
	{
		$iFailures = 0;
		$oCacher = $this->cacher();
		if ($oCacher) {
			foreach ($this->cacherKeys() as $sKey) {
				$sValue = $oCacher->Get($sKey);
				if (\is_numeric($sValue)) {
					$iFailures = \max($iFailures, (int) $sValue);
				}
			}
		}
		return $iFailures;
	}

	/**
	 * @return int
	 */
	private function getLimit()
	{
		$iConfigLimit = (int) $this->Config()->Get('plugin', 'error_limit', 0);
		if (0 < $iConfigLimit) {
			$iConfigLimit -= $this->failures();
		}

		return $iConfigLimit;
	}

	/**
	 * @return void
	 */
	public function FilterAppDataPluginSection(bool $bAdmin, bool $bAuth, array &$aConfig) : void
	{
		if (!$bAdmin && !$bAuth) {
			$aConfig['show_captcha_on_login'] = 1 > $this->getLimit();;
		}
	}

	public function BeforeLogin()
	{
		if (0 >= $this->getLimit()) {
			$bResult = false;

			$HTTP = \Tachyon\Util\HTTP\Request::factory();
			$oResponse = $HTTP->doRequest('POST', 'https://www.recaptcha.net/recaptcha/api/siteverify', array(
				'secret' => $this->Config()->Get('plugin', 'private_key', ''),
				'response' => $this->Manager()->Actions()->GetActionParam('RecaptchaResponse', '')
			));

			if ($oResponse) {
				$aResp = \json_decode($oResponse->body, true);
				if (\is_array($aResp) && isset($aResp['success']) && $aResp['success']) {
					$bResult = true;
				}
			}

			if (!$bResult) {
				$oLogger = $this->Manager()->Actions()->Logger();
				$oLogger && $oLogger->Write('RecaptchaResponse: ' . ($oResponse ? $oResponse->body : 'no answer'));
				throw new \Tachyon\Exceptions\ClientException(105);
			}
		}
	}

	/**
	 * @param string $sAction
	 * @param array $aResponse
	 */
	public function AfterLogin(array &$aResponse)
	{
		if (isset($aResponse['Result'])) {
			$oCacher = $this->cacher();
			$iConfigLimit = (int) $this->Config()->Get('plugin', 'error_limit', 0);

			if (0 < $iConfigLimit && $oCacher) {
				foreach ($this->cacherKeys() as $sKey) {
					if (false === $aResponse['Result']) {
						$sValue = $oCacher->Get($sKey);
						$oCacher->Set($sKey, (string) ((\is_numeric($sValue) ? (int) $sValue : 0) + 1));
					} else {
						$oCacher->Delete($sKey);
					}
				}
				if (false === $aResponse['Result'] && $iConfigLimit <= $this->failures()) {
					$aResponse['Captcha'] = true;
				}
			}
		}
	}

	public function ContentSecurityPolicy(\Tachyon\Util\HTTP\CSP $CSP)
	{
		$CSP->add('script-src', 'https://www.gstatic.com/recaptcha/');
		$CSP->add('script-src', 'https://www.recaptcha.net/recaptcha/');
		$CSP->add('frame-src', 'https://www.recaptcha.net/recaptcha/');
	}

}
