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
		if (!\Tachyon\Util\File\Temporary::isPrivateDir($tmpdir)) {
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
