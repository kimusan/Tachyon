<?php

// Name this file as "include.php" to enable it.

//header('Strict-Transport-Security: max-age=31536000');

/**
 * Uncomment to use gzip compressed output
 */
//define('USE_GZIP', 1);

/**
 * Uncomment to use brotli compressed output
 */
//define('USE_BROTLI', 1);

/**
 * Uncomment to enable multiple domain installation.
 */
//define('MULTIDOMAIN', 1);

/**
 * Uncomment to disable APCU.
 */
//define('APP_USE_APCU_CACHE', false);

/**
 * Custom 'data' folder path
 */
if (class_exists('OC')) {
	$_dataDir = \rtrim(\trim(\OC::$server->get(\OCP\IConfig::class)->getSystemValue('datadirectory', '')), '\\/');
	// Tachyon's data lives in appdata_tachyon. An install that came from
	// SnappyMail gets a copy of appdata_snappymail there from the repair step
	// (Migration\InstallStep); until that ran, it still reads the original.
	// A folder counts once it has its SALT.php: without it, everything stored
	// encrypted is unreadable, so a half-made folder must not win.
	$_path = $_dataDir . '/appdata_tachyon/';
	$_legacyPath = $_dataDir . '/appdata_snappymail/';
	define('APP_DATA_FOLDER_PATH',
		!\is_file($_path . 'SALT.php') && \is_file($_legacyPath . 'SALT.php') ? $_legacyPath : $_path);
	unset($_dataDir, $_path, $_legacyPath);
} else {
	http_response_code(400);
	header($_SERVER['SERVER_PROTOCOL'].' 400 Bad Request', true, 400);
	error_log("Tachyon outside Nextcloud {$_SERVER['REQUEST_URI']}");
	exit('Not inside Nextcloud');
//	define('APP_DATA_FOLDER_PATH', dirname(__DIR__) . '/snappymail-data/');
//	define('APP_DATA_FOLDER_PATH', '/var/external-snappymail-data-folder/');
}

/**
 * Additional configuration file name
 */
//define('APP_CONFIGURATION_NAME', $_SERVER['HTTP_HOST'].'.ini');

/**
 * Also update extensions on upgrade
 */
define('TACHYON_UPDATE_PLUGINS', 1);
