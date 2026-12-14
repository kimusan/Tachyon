<?php

namespace OCA\Tachyon\Util;

use OCP\Server;
use OCP\IUserSession;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\App\IAppManager;
use OCP\ISession;
use OCP\IGroupManager;

class TachyonResponse extends \OCP\AppFramework\Http\Response
{
	public function render(): string
	{
		$data = '';
		$i = \ob_get_level();
		while ($i--) {
			$data .= \ob_get_clean();
		}
		return $data;
	}
}

class TachyonHelper
{

	public static function loadApp() : void
	{
		if (\class_exists('Tachyon\\Api')) {
			return;
		}

		// Nextcloud the default spl_autoload_register() not working
		\spl_autoload_register(function($sClassName){
			$file = TACHYON_LIBRARIES_PATH . \strtolower(\strtr($sClassName, '\\', DIRECTORY_SEPARATOR)) . '.php';
			if (\is_file($file)) {
				include_once $file;
			}
		});

		$_ENV['TACHYON_INCLUDE_AS_API'] = true;

//		define('APP_VERSION', '0.0.0');
//		define('APP_INDEX_ROOT_PATH', __DIR__ . DIRECTORY_SEPARATOR);
//		include APP_INDEX_ROOT_PATH.'snappymail/v/'.APP_VERSION.'/include.php';
//		define('APP_DATA_FOLDER_PATH', \rtrim(\trim(\OC::$server->getSystemConfig()->getValue('datadirectory', '')), '\\/').'/appdata_tachyon/');

		$app_dir = \dirname(\dirname(__DIR__)) . '/app';

		/**
		 * index.php only defines APP_VERSION when nothing else has, so another app
		 * loaded earlier in the same request wins. SnappyMail's Nextcloud app does
		 * exactly that, and index.php then looks for a version directory this
		 * package never shipped, prints [105] and calls exit(), taking the whole
		 * request with it. Refuse here instead, where the caller can handle it.
		 */
		if (\defined('APP_VERSION') && !\is_dir($app_dir . '/tachyon/v/' . APP_VERSION)) {
			throw new \RuntimeException(
				'Tachyon cannot start because APP_VERSION is already set to ' . APP_VERSION
				. ', which is not a version this app ships. Another mail app, usually SnappyMail,'
				. ' is loaded in the same request. Disable or remove it.'
			);
		}

		require_once $app_dir . '/index.php';
	}

	public static function startApp(bool $handle = false)
	{
		static::loadApp();

		$oConfig = \Tachyon\Api::Config();

		if (false !== \stripos(\php_sapi_name(), 'cli')) {
			return;
		}

		try {
			$oActions = \Tachyon\Api::Actions();
			$user = Server::get(IUserSession::class)->getUser();
			$user && static::bindSessionToUser($oActions, $user->getUID());
			if (isset($_GET[$oConfig->Get('security', 'admin_panel_key', 'admin')])) {
				if ($oConfig->Get('security', 'allow_admin_panel', true)
				&& $user
				&& Server::get(IGroupManager::class)->isAdmin($user->getUID())
				&& !$oActions->IsAdminLoggined(false)
				) {
					$sRand = $oActions->newAdminSession();
					$sToken = \Tachyon\Utils::EncodeKeyValuesQ(array('token', $sRand));
					\Tachyon\Util\Cookies::set('smadmin', $sToken);
				}
			} else {
				$doLogin = !$oActions->getMainAccountFromToken(false);
				$aCredentials = static::getLoginCredentials();
/*
				// NC25+ workaround for Impersonate plugin
				// https://github.com/the-djmaze/snappymail/issues/561#issuecomment-1301317723
				// https://github.com/nextcloud/server/issues/34935#issuecomment-1302145157
				require \OC::$SERVERROOT . '/version.php';
//				\OC\SystemConfig
//				file_get_contents(\OC::$SERVERROOT . 'config/config.php');
//				$CONFIG['version']
				if (24 < $OC_Version[0]) {
					$ocSession = Server::get(ISession::class);
					$ocSession->reopen();
					if (!$doLogin && $ocSession['tachyon-uid'] && $ocSession['tachyon-uid'] != $aCredentials[0]) {
						// UID changed, Impersonate plugin probably active
						$oActions->Logout(true);
						$doLogin = true;
					}
					$ocSession->set('tachyon-uid', $aCredentials[0]);
				}
*/
				if ($doLogin && $aCredentials[1] && $aCredentials[2]) {
					$isOIDC = \str_starts_with((string) $aCredentials[2], 'oidc_login|');
					try {
						$ocSession = Server::get(ISession::class);
						// No remember-me: Nextcloud's own session decides how long
						// this lasts, and the next visit logs in again anyway
						$oActions->LoginProcess($aCredentials[1], $aCredentials[2]);
					} catch (\Throwable $e) {
						// Login failure, reset password to prevent more attempts
						if (!$isOIDC) {
							$user = Server::get(IUserSession::class)->getUser();
							$sUID = $user ? $user->getUID() : null;
							if ($sUID) {
								$session = Server::get(ISession::class);
								$session['tachyon-passphrase'] = '';
								Server::get(IConfig::class)->setUserValue($sUID, 'tachyon', 'passphrase', '');
								\Tachyon\Util\Log::error('Nextcloud', $e->getMessage());
							}
						}
					}
				}
			}

			if ($handle) {
				\header_remove('Content-Security-Policy');
				\Tachyon\Service::Handle();
				// https://github.com/the-djmaze/snappymail/issues/1069
				exit;
//				return new TachyonResponse();
			}
		} catch (\Throwable $e) {
			// Ignore login failure
		}
	}

	/**
	 * A Tachyon session, and its remember-me cookie, outlive the Nextcloud
	 * session they were made in. A Nextcloud session that ran out, or a browser
	 * closed without logging out, left them to whoever logged in to Nextcloud
	 * next on that browser, who then got the previous user's mailbox. A cookie
	 * now records whose they are, and anyone else's are ended first, the admin
	 * panel session included.
	 */
	private static function bindSessionToUser(\Tachyon\Actions $oActions, string $sUID) : void
	{
		$sMark = \hash_hmac('sha256', 'nextcloud-uid:' . $sUID, APP_SALT);
		if (!\hash_equals($sMark, (string) \Tachyon\Util\Cookies::get('smncuid'))) {
			$oActions->DoLogout();
			\Tachyon\Util\Cookies::clear('smadmin');
			\Tachyon\Util\Cookies::set('smncuid', $sMark);
		}
	}

	// Check if OpenID Connect (OIDC) is enabled and used for login
	// https://apps.nextcloud.com/apps/oidc_login
	public static function isOIDCLogin() : bool
	{
		$config = Server::get(IConfig::class);
		if ($config->getAppValue('tachyon', 'tachyon-autologin-oidc', false)) {
			// Check if the OIDC Login app is enabled
			if (Server::get(IAppManager::class)->isEnabledForUser('oidc_login')) {
				// Check if session is an OIDC Login
				$ocSession = Server::get(ISession::class);
				if ($ocSession->get('is_oidc')) {
					// IToken->getPassword() ???
					if ($ocSession->get('oidc_access_token')) {
						return true;
					}
					\Tachyon\Util\Log::debug('Nextcloud', 'OIDC access_token missing');
				} else {
					\Tachyon\Util\Log::debug('Nextcloud', 'No OIDC login');
				}
			} else {
				\Tachyon\Util\Log::debug('Nextcloud', 'OIDC login disabled');
			}
		}
		return false;
	}

	private static function getLoginCredentials() : array
	{
		$user = Server::get(IUserSession::class)->getUser();
		$sUID = $user ? $user->getUID() : '';
		$config = Server::get(IConfig::class);
		$ocSession = Server::get(ISession::class);

		if (!$sUID) {
			return ['', '', ''];
		}

		// If the user has set credentials for Tachyon in their personal settings,
		// this has the first priority.
		$sEmail = $config->getUserValue($sUID, 'tachyon', 'tachyon-email');
		$sPassword = $config->getUserValue($sUID, 'tachyon', 'passphrase')
			?: $config->getUserValue($sUID, 'tachyon', 'tachyon-password');
		if ($sEmail && $sPassword) {
			$sPassword = static::decodePassword($sPassword, \md5($sEmail));
			if ($sPassword) {
				return [$sUID, $sEmail, $sPassword];
			} else {
				\Tachyon\Util\Log::debug('Nextcloud', 'decodePassword failed for getUserValue');
			}
		}

		// If the current user ID is identical to login ID (not valid when using account switching),
		// this has the second priority.
		// Note: $ocSession array access is supported but deprecated? ISession implements ArrayAccess.
		if ($ocSession['tachyon-nc-uid'] == $sUID) {

			// If OpenID Connect (OIDC) is enabled and used for login, use this.
			if (static::isOIDCLogin()) {
				$sEmail = $config->getUserValue($sUID, 'settings', 'email');
				// LoginProcess() takes a SensitiveString: a plain string threw a
				// TypeError, which the caller swallowed as a failed login
				return [$sUID, $sEmail, new \Tachyon\Util\SensitiveString("oidc_login|{$sUID}")];
			}

			// Only use the user's password in the current session if they have
			// enabled auto-login using Nextcloud username or email address.
			$sEmail = '';
			$sPassword = '';
			if ($config->getAppValue('tachyon', 'tachyon-autologin', false)) {
				$sEmail = $sUID;
				$sPassword = $ocSession['tachyon-passphrase'];
			} else if ($config->getAppValue('tachyon', 'tachyon-autologin-with-email', false)) {
				$sEmail = $config->getUserValue($sUID, 'settings', 'email');
				$sPassword = $ocSession['tachyon-passphrase'];
			} else {
				\Tachyon\Util\Log::debug('Nextcloud', 'tachyon-autologin is off');
			}
			if ($sPassword) {
				return [$sUID, $sEmail, static::decodePassword($sPassword, $sUID)];
			}
		} else {
			\Tachyon\Util\Log::debug('Nextcloud', "tachyon-nc-uid mismatch '{$ocSession['tachyon-nc-uid']}' != '{$sUID}'");
		}

		return [$sUID, '', ''];
	}

	public static function getAppUrl() : string
	{
		return Server::get(IURLGenerator::class)->linkToRoute('tachyon.page.appGet');
	}

	public static function normalizeUrl(string $sUrl) : string
	{
		$sUrl = \rtrim(\trim($sUrl), '/\\');
		if ('.php' !== \strtolower(\substr($sUrl, -4))) {
			$sUrl .= '/';
		}

		return $sUrl;
	}

	public static function encodePassword(
		#[\SensitiveParameter]
		string $sPassword,
		string $sSalt
	) : string
	{
		static::loadApp();
		return \Tachyon\Util\Crypt::EncryptUrlSafe($sPassword, $sSalt);
	}

	public static function decodePassword(string $sPassword, string $sSalt) : ?\Tachyon\Util\SensitiveString
	{
		static::loadApp();
		$result = \Tachyon\Util\Crypt::DecryptUrlSafe($sPassword, $sSalt);
		return $result ? new \Tachyon\Util\SensitiveString($result) : null;
	}
}
