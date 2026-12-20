<?php

namespace Tachyon\Util\File;

class Temporary
{
	protected string $filename = '';

	/**
	 * $dir, usually in the shared temporary directory, created if missing.
	 * True only when it is a directory (not a link) owned by this process
	 * that nobody else can enter: otherwise another local user who made it
	 * first could swap the files in it for links.
	 */
	public static function isPrivateDir(string $dir) : bool
	{
		\clearstatcache();
		\is_dir($dir) || \is_link($dir) || @\mkdir($dir, 0700);
		if (\is_link($dir) || !\is_dir($dir)) {
			return false;
		}
		$stat = \stat($dir);
		// Without posix, getmyuid() is the script's owner, not this process:
		// take the owner of a file made just now
		if (\function_exists('posix_geteuid')) {
			$uid = \posix_geteuid();
		} else {
			$file = @\tempnam(\sys_get_temp_dir(), 'uid');
			$uid = $file ? \fileowner($file) : \getmyuid();
			$file && \unlink($file);
		}
		return $stat['uid'] === $uid && !($stat['mode'] & 0077);
	}

	/**
	 * <temp dir>/tachyon, or where another user made that, a tmp folder in
	 * the data folder
	 */
	public static function dir() : string
	{
		$shared = \sys_get_temp_dir() . '/tachyon';
		if (static::isPrivateDir($shared)) {
			return $shared;
		}
		$data = \defined('APP_PRIVATE_DATA') ? \APP_PRIVATE_DATA . 'tmp' : '';
		if ($data && static::isPrivateDir($data)) {
			return $data;
		}
		throw new \RuntimeException("Neither '{$shared}' nor '{$data}' is a directory owned by this user and closed to others; no temporary files");
	}

	function __construct(string $name, bool $prefix = true)
	{
		$tmpdir = static::dir();
		if ($prefix) {
			$this->filename = @\tempnam($tmpdir, $name);
		} else {
			$this->filename = $tmpdir . '/' . $name;
		}
	}

	function __destruct()
	{
		$this->filename && \unlink($this->filename);
	}

	function __toString() : string
	{
		return $this->filename;
	}

	public function filename() : string
	{
		return $this->filename;
	}

	private $fp = null;
	public function fopen()/* : resource|false*/
	{
		if (!$this->fp) {
			$this->fp = \fopen($this->filename, 'r+b');
		}
		return $this->fp;
	}

	public function writeFromStream(/*resource*/ $from)/* : int|false*/
	{
		$fp = $this->fopen();
//		return \stream_copy_to_stream($from, $fp); // Fails
		$bytes = 0;
		while (!\feof($from)) $bytes += \fwrite($fp, \fread($from, 8192));
		return $bytes;
	}

	public function putContents($data, int $flags = 0)/* : int|false*/
	{
		return \file_put_contents($this->filename, $data /*, $flags, $context*/);
	}

	public function getContents()/* : string|false*/
	{
		return \file_get_contents($this->filename);
	}
}
