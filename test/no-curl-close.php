<?php

// Run with: php test/no-curl-close.php
// curl_close() has done nothing since PHP 8.0 and is deprecated in PHP 8.5,
// where every call logs a deprecation notice. (SnappyMail fb3c4eeed)
function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$root = dirname(__DIR__);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$found = [];
foreach ($it as $file) {
	$path = substr($file->getPathname(), strlen($root) + 1);
	if ('php' === $file->getExtension() && preg_match('#^(plugins|tachyon|integrations)/#', $path)
		&& preg_match('/(?<![\w>:$])curl_close\s*\(/', file_get_contents($file->getPathname()))
	) {
		$found[] = $path;
	}
}
check([] === $found, 'curl_close() is still called in: '.implode(', ', $found));

echo "no-curl-close: ok\n";
