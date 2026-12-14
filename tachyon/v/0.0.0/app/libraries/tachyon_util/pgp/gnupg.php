<?php

namespace Tachyon\Util\PGP;

defined('GNUPG_SIG_MODE_NORMAL') || define('GNUPG_SIG_MODE_NORMAL', 0);
defined('GNUPG_SIG_MODE_DETACH') || define('GNUPG_SIG_MODE_DETACH', 1);
defined('GNUPG_SIG_MODE_CLEAR') || define('GNUPG_SIG_MODE_CLEAR', 2);

use Tachyon\Util\GPG\PGP as GPG;

abstract class GnuPG
{
	public static function isSupported() : bool
	{
		return GPG::isSupported() || PECL::isSupported();
	}

	/**
	 * A short path for a homedir whose own path is too long for gpg's sockets:
	 * a symbolic link in $tmpdir. $tmpdir is usually in the shared temporary
	 * directory, so it is only used when this process owns it and nobody else
	 * can write to it, and a link is only used when it points at $homedir.
	 */
	public static function shortHomedir(string $homedir, string $tmpdir) : ?string
	{
		\clearstatcache();
		\is_dir($tmpdir) || \is_link($tmpdir) || @\mkdir($tmpdir, 0700);
		if (\is_link($tmpdir) || !\is_dir($tmpdir)) {
			return null;
		}
		$stat = \stat($tmpdir);
		// Without posix, getmyuid() is the script's owner, not this process:
		// take the owner of a file made just now
		if (\function_exists('posix_geteuid')) {
			$uid = \posix_geteuid();
		} else {
			$file = @\tempnam(\sys_get_temp_dir(), 'uid');
			$uid = $file ? \fileowner($file) : \getmyuid();
			$file && \unlink($file);
		}
		if ($stat['uid'] !== $uid || ($stat['mode'] & 0077)) {
			\Tachyon\Util\Log::warning('GnuPG', "'{$tmpdir}' is not private to this user, not used");
			return null;
		}
		$link = $tmpdir . '/' . \md5($homedir);
		if (\is_link($link) && \readlink($link) !== $homedir) {
			\unlink($link);
		}
		if ((\is_link($link) && \readlink($link) === $homedir) || @\symlink($homedir, $link)) {
			return $link;
		}
		return null;
	}

	/**
	 * The PHP user's home directory, for the ~/.gnupg fallback. Without HOME,
	 * "echo ~" can answer a literal "~", which made a relative path.
	 */
	public static function home() : string
	{
		$home = ($_SERVER['HOME'] ?? '') ?: \exec('echo ~');
		return ('' !== $home && '~' !== $home) ? $home : \dirname(\getcwd());
	}

	private static $instance = null;
	public static function getInstance(string $homedir) : ?PGPInterface
	{
		if (!static::$instance) {
			if (GPG::isSupported()) {
				static::$instance = new GPG($homedir);
			}
			else if (PECL::isSupported()) {
				static::$instance = new PECL($homedir);
			}
		}
		return static::$instance;
	}
}
