<?php

class WhiteListPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME = 'Whitelist',
		VERSION = '2.3',
		RELEASE = '2026-12-10',
		REQUIRED = '2.5.0',
		CATEGORY = 'Login',
		DESCRIPTION = 'Simple login whitelist (with wildcard and exceptions functionality).';

	public function Init() : void
	{
		// On the account rather than the typed login: that is the address after
		// the default domain is added and login plugins have mapped it, and it
		// is checked again whenever a session is resumed, so a listing takes
		// effect at once. On the typed login, "user" got past "*@example.com"
		// with example.com as the default domain.
		$this->addHook('filter.account', 'FilterAccount');
	}

	/**
	 * @throws \Tachyon\Exceptions\ClientException
	 */
	public function FilterAccount(\Tachyon\Model\Account $oAccount)
	{
		$sEmail = $oAccount->Email();
		$this->FilterLoginCredentials($sEmail);
	}

	/**
	 * @throws \Tachyon\Exceptions\ClientException
	 */
	public function FilterLoginCredentials(string &$sEmail)
	{
		$sWhiteList = \trim($this->Config()->Get('plugin', 'white_list', ''));
		if (\strlen($sWhiteList) && !\Tachyon\Plugins\Helper::ValidateWildcardValues($sEmail, $sWhiteList)) {
			$sExceptions = \trim($this->Config()->Get('plugin', 'exceptions', ''));
			if (!\strlen($sExceptions) || \Tachyon\Plugins\Helper::ValidateWildcardValues($sEmail, $sExceptions)) {
				throw new \Tachyon\Exceptions\ClientException(
					$this->Config()->Get('plugin', 'auth_error', false)
					? \Tachyon\Notifications::AuthError
					: \Tachyon\Notifications::AccountNotAllowed
				);
			}
		}
	}

	/**
	 * @return array
	 */
	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('auth_error')->SetLabel('Auth Error')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::BOOL)
				->SetDescription('Throw an authentication error instead of an access error.')
				->SetDefaultValue(false),
			\Tachyon\Plugins\Property::NewInstance('white_list')->SetLabel('White List')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Emails white list, space as delimiter, wildcard supported.')
				->SetDefaultValue('*@domain1.com user@domain2.com'),
			\Tachyon\Plugins\Property::NewInstance('exceptions')->SetLabel('Exceptions')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Exceptions for white list, space as delimiter, wildcard supported.')
				->SetDefaultValue('demo@domain1.com *@domain2.com admin@*')
		);
	}
}
