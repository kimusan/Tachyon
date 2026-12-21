<?php

/**
 * The data folder of an install that sets no path of its own, under $sRoot
 * (the folder with index.php, ending in a separator).
 *
 * The zip and tar releases used data/, a fixed path in the document root
 * that web servers ignoring .htaccess serve to anyone. A new install gets
 * data-<32 hex digits>/ instead, which cannot be guessed. A data/ that holds
 * an install keeps being used; the release's own data/ holds only
 * .htaccess, README.md and VERSION, which does not count.
 *
 * Requests that start a new install together each create a folder; a lock
 * on index.php lets one of them create it and the others find it. Where
 * $sRoot is not writable, this stays with data/, as before.
 */
function tachyon_data_folder(string $sRoot) : string
{
	$sLegacy = $sRoot . 'data/';
	if (is_file($sLegacy . 'INSTALLED') || is_file($sLegacy . 'SALT.php') || is_dir($sLegacy . '_data_')) {
		return $sLegacy;
	}

	$find = function () use ($sRoot) : ?string {
		$aNames = [];
		foreach (scandir($sRoot) ?: [] as $sName) {
			if (preg_match('/^data-[0-9a-f]{32}$/D', $sName) && is_dir($sRoot . $sName)) {
				$aNames[] = $sName;
			}
		}
		sort($aNames);
		return $aNames ? $sRoot . $aNames[0] . '/' : null;
	};

	$sFolder = $find();
	if (!$sFolder && is_writable($sRoot) && is_file($sRoot . 'index.php')
	 && ($rLock = fopen($sRoot . 'index.php', 'r'))) {
		flock($rLock, LOCK_EX);
		$sFolder = $find();
		if (!$sFolder) {
			$sNew = $sRoot . 'data-' . bin2hex(random_bytes(16));
			if (mkdir($sNew, 0700)) {
				$sFolder = $sNew . '/';
			}
		}
		flock($rLock, LOCK_UN);
		fclose($rLock);
	}

	return $sFolder ?: $sLegacy;
}
