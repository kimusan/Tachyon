<?php
// https://docs.nextcloud.com/server/19/developer_manual/app/repair.html
namespace OCA\Tachyon\Migration;

use OCA\Tachyon\AppInfo\Application;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use OCP\App\IAppManager;

/**
 * Note: this is not run at install, but when:
 * - app is enabled in Admin -> Settings -> Apps
 * - after upgrade
 */
class InstallStep implements IRepairStep
{
	private IAppManager $appManager;
	private IConfig $config;
	private LoggerInterface $logger;

	public function __construct(IAppManager $appManager, IConfig $config, LoggerInterface $logger) {
		$this->appManager = $appManager;
		$this->config = $config;
		$this->logger = $logger;
	}

	public function getName() {
		return 'Setup Tachyon';
	}

	/**
	 * An install that came from SnappyMail ran on SnappyMail's own data folder,
	 * appdata_snappymail. Sharing it broke both ways: SnappyMail, still
	 * installed, read data Tachyon had changed, and when SnappyMail recreated
	 * a folder someone had renamed to appdata_tachyon, Tachyon switched to it
	 * and lost its settings (#231). So Tachyon gets a copy of its own, once;
	 * the original is left as it is, for SnappyMail or for going back.
	 *
	 * The copy is made under another name and renamed when complete, so an
	 * interrupted run never leaves a folder that app/include.php would take.
	 * Caches are left out; they are rebuilt.
	 */
	private function copyLegacyData(IOutput $output) : void
	{
		$sDataDir = \rtrim(\trim($this->config->getSystemValue('datadirectory', '')), '\\/');
		$sTarget = $sDataDir . '/appdata_tachyon';
		$sSource = $sDataDir . '/appdata_snappymail';
		if (\is_file($sTarget . '/SALT.php') || !\is_file($sSource . '/SALT.php')) {
			return;
		}

		$output->info('Copy appdata_snappymail to appdata_tachyon');
		$sTemp = $sTarget . '.copying';
		if (\file_exists($sTemp)) {
			// Left by an interrupted run of this step, nothing else writes there
			static::removeTree($sTemp);
		}
		\mkdir($sTemp, 0700);
		$iFiles = 0;
		$oIterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator($sSource, \FilesystemIterator::SKIP_DOTS),
				// _data_/<name>/cache
				fn($oItem, $sPath, $oDir) => !($oItem->isDir() && 'cache' === $oItem->getFilename()
					&& '_data_' === \basename(\dirname($oItem->getPath())))
			),
			\RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($oIterator as $oItem) {
			$sPath = $sTemp . '/' . $oIterator->getSubPathname();
			$iMode = \fileperms($oItem->getPathname()) & 0777;
			if ($oItem->isLink()) {
				\symlink(\readlink($oItem->getPathname()), $sPath);
			} else if ($oItem->isDir()) {
				\mkdir($sPath, $iMode);
			} else if (\copy($oItem->getPathname(), $sPath)) {
				\chmod($sPath, $iMode);
				++$iFiles;
			} else {
				throw new \RuntimeException("Could not copy {$oItem->getPathname()} to {$sPath}");
			}
		}

		// A folder without SALT.php, from an earlier manual attempt for
		// instance, is moved aside rather than removed
		if (\file_exists($sTarget)) {
			$sAside = $sTarget . '.incomplete-' . \date('Ymd-His');
			\rename($sTarget, $sAside);
			$output->warning("appdata_tachyon had no SALT.php, moved it to " . \basename($sAside));
		}
		if (!\rename($sTemp, $sTarget)) {
			throw new \RuntimeException("Could not rename {$sTemp} to {$sTarget}");
		}
		$output->info("Copied {$iFiles} files; appdata_snappymail is unchanged");
		$this->logger->info("Tachyon: copied appdata_snappymail to appdata_tachyon ({$iFiles} files)");
		if (\defined('APP_DATA_FOLDER_PATH') && \rtrim(APP_DATA_FOLDER_PATH, '/') !== $sTarget) {
			// Tachyon was loaded earlier in this process, on the old folder
			$output->warning('Tachyon already runs on appdata_snappymail in this process;'
				. ' run "occ maintenance:repair" to finish the setup on appdata_tachyon');
		}
	}

	private static function removeTree(string $sDir) : void
	{
		$oIterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($sDir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($oIterator as $oItem) {
			$oItem->isDir() && !$oItem->isLink() ? \rmdir($oItem->getPathname()) : \unlink($oItem->getPathname());
		}
		\rmdir($sDir);
	}

	public function run(IOutput $output) {

		$output->info('clearstatcache');
		\clearstatcache();
		\clearstatcache(true);
		$output->info('opcache_reset');
		// opcache_reset is a terrible solution, but certain Nextcloud setups have issues
		\is_callable('opcache_reset') && \opcache_reset();

		// Before loadApp(), which fixes the data folder for this process
		$this->copyLegacyData($output);

		$output->info('Load App');
		\OCA\Tachyon\Util\TachyonHelper::loadApp();

		$output->info('Fix permissions');
		\Tachyon\Util\Upgrade::fixPermissions();

		$app_dir = \dirname(\dirname(__DIR__)) . '/app';
//		$app_dir = \rtrim(APP_INDEX_ROOT_PATH, '\\/');

		// https://github.com/the-djmaze/snappymail/issues/790#issuecomment-1366527884
		if (!\file_exists($app_dir . '/.htaccess') && \file_exists($app_dir . '/_htaccess')) {
			\rename($app_dir . '/_htaccess', $app_dir . '/.htaccess');
		}
		if (!\file_exists(APP_VERSION_ROOT_PATH . 'app/.htaccess') && \file_exists(APP_VERSION_ROOT_PATH . 'app/_htaccess')) {
			\rename(APP_VERSION_ROOT_PATH . 'app/_htaccess', APP_VERSION_ROOT_PATH . 'app/.htaccess');
		}
//		if (!\file_exists(APP_VERSION_ROOT_PATH . 'static/.htaccess') && \file_exists(APP_VERSION_ROOT_PATH . 'static/_htaccess')) {
//			\rename(APP_VERSION_ROOT_PATH . 'static/_htaccess', APP_VERSION_ROOT_PATH . 'static/.htaccess');
//		}

		$oConfig = \Tachyon\Api::Config();
		$bSave = false;

		$sCorrectAppPath = $this->appManager->getAppWebPath('tachyon') . '/app/';
		$sCurrentAppPath = $oConfig->Get('webmail', 'app_path');
		if ($sCurrentAppPath !== $sCorrectAppPath) {
			$output->info('Set config [webmail]app_path');
			$oConfig->Set('webmail', 'app_path', $sCorrectAppPath);
			if (!$sCurrentAppPath) {
				// First install only
				$oConfig->Set('webmail', 'allow_languages_on_settings', false);
				$oConfig->Set('login', 'allow_languages_on_login', false);
			}
			$bSave = true;
		}

		// Always reinstall the nextcloud plugin to ensure it matches the current Tachyon version.
		// Skipping this for existing dirs left snappymail-era plugins in place for migrating users.
		$output->info('Install extension: nextcloud');
		\Tachyon\Util\Repository::installPackage('plugin', 'nextcloud');
		$oConfig->Set('plugins', 'enable', true);
		$aList = \Tachyon\Util\Repository::getEnabledPackagesNames();
		$aList[] = 'nextcloud';
		$oConfig->Set('plugins', 'enabled_list', \implode(',', \array_unique($aList)));
		if (!$sCurrentAppPath) {
			$oConfig->Set('webmail', 'theme', 'NextcloudV25+');
		}
		$bSave = true;

		$sPassword = $oConfig->Get('security', 'admin_password');
		if ('12345' == $sPassword || !$sPassword) {
			$output->info('Generate admin password');
			$sPassword = \substr(\base64_encode(\random_bytes(16)), 0, 12);
			$oConfig->SetPassword(new \Tachyon\Util\SensitiveString($sPassword));
			\Tachyon\Utils::saveFile(APP_PRIVATE_DATA . 'admin_password.txt', $sPassword . "\n");
			$bSave = true;
		}

		// Pre-configure domain
		$oProvider = \Tachyon\Api::Actions()->DomainProvider();
		$oDomain = $oProvider->Load('nextcloud');
		if (!$oDomain) {
			$output->info('Add nextcloud as domain');
//			$oDomain = \Tachyon\Model\Domain::fromIniArray('nextcloud', []);
			$oDomain = new \Tachyon\Model\Domain('nextcloud');
			$iSecurityType = \MailSo\Net\Enumerations\ConnectionSecurityType::NONE;
			$oDomain->ImapSettings()->host = 'localhost';
			$oDomain->ImapSettings()->type = $iSecurityType;
			$oDomain->ImapSettings()->shortLogin = true;
			$oDomain->SieveSettings()->enabled = true;
			$oDomain->SieveSettings()->host = 'localhost';
			$oDomain->SieveSettings()->type = $iSecurityType;
			$oDomain->SmtpSettings()->host = 'localhost';
			$oDomain->SmtpSettings()->type = $iSecurityType;
			$oDomain->SmtpSettings()->shortLogin = true;
			$oProvider->Save($oDomain);
			if (!$oConfig->Get('login', 'default_domain', '')) {
				$oConfig->Set('login', 'default_domain', 'nextcloud');
				$bSave = true;
			}
		}

		if ($bSave) {
			$oConfig->Save()
				? $output->info('Config saved')
				: $output->info('Config failed');
		} else {
			$output->info('Config not changed');
		}

		// check if admins provided additional/custom initial config file
		// https://docs.nextcloud.com/server/latest/admin_manual/configuration_server/occ_command.html#setting-a-single-configuration-value
		// ex: php occ config:app:set snappymail custom_config_file --value="/path/to/config.php"
		// https://github.com/the-djmaze/snappymail/pull/1197
		try {
			$customConfigFile = $this->config->getAppValue(Application::APP_ID, 'custom_config_file');
			if ($customConfigFile) {
				$output->info("Load custom config: {$customConfigFile}");
				if (!\str_contains($customConfigFile, ':') && \is_readable($customConfigFile)) {
					require $customConfigFile;
				} else {
					throw new \Exception("not found {$customConfigFile}");
				}
			}
		} catch (\Throwable $e) {
			$output->warning("custom config error: " . $e->getMessage());
			$this->logger->error("custom config error: " . $e->getMessage());
		}
	}
}
