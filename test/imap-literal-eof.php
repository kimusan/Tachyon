<?php

// Run with: php test/imap-literal-eof.php
// A FETCH literal announces its length, {N}, and the literal stream wrapper
// reads until it has N bytes. When the connection ended sooner, fread()
// returned '' rather than false, and the loop spun at full CPU until the
// time limit. It now stops at the end of the connection with what it has.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Exits itself: once Api::Actions() has run, MailSo's exception handler
// turns an uncaught exception into exit code 0
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: {$message}\n");
		exit(1);
	}
}

// The server announces 1000 bytes, sends 11, and closes the connection
[$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
fwrite($server, 'hello world');
fclose($server);

$literal = \MailSo\Base\StreamWrappers\Literal::CreateStream($client, 1000);
// Before, this never returned: the time limit ends it
set_time_limit(5);
$started = microtime(true);
$data = stream_get_contents($literal);
set_time_limit(0);

check('hello world' === $data, 'read ' . json_encode($data));
check(feof($literal), 'not at its end');
check(microtime(true) - $started < 1, 'took ' . round(microtime(true) - $started, 2) . ' s');

// A literal that arrives whole is read as before
[$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
fwrite($server, "0123456789 and the rest of the response\r\n");
$literal = \MailSo\Base\StreamWrappers\Literal::CreateStream($client, 10);
check('0123456789' === stream_get_contents($literal), 'whole literal');
check(' and the rest' === fread($client, 13), 'read past the literal');

echo "ok\n";
