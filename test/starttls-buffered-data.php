<?php

// Run with: php test/starttls-buffered-data.php   (needs openssl)
// After its reply to STARTTLS a server sends nothing until TLS has begun.
// Someone on the way can append lines to that plain reply; PHP reads them
// into its buffer with the reply and, once TLS is on, hands them out as the
// first protected data. IMAP, SMTP and Sieve all go through EnableCrypto(),
// which now refuses to start TLS with such data waiting.
//
// A small TLS server on 127.0.0.1 sends the plain reply, with or without an
// extra line, then starts TLS.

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

if ('server' === ($argv[1] ?? '')) {
	[, , $port, $reply, $pem, $ready] = $argv;
	$srv = stream_socket_server("tcp://127.0.0.1:{$port}", $e, $es, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
		stream_context_create(['ssl' => ['local_cert' => $pem]]));
	touch($ready);
	$c = stream_socket_accept($srv, 10);
	fwrite($c, json_decode($reply));
	stream_set_timeout($c, 2);
	@stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
	@fwrite($c, "* REAL\r\n");
	sleep(1);
	exit;
}

$dir = sys_get_temp_dir() . '/starttls-' . bin2hex(random_bytes(4));
mkdir($dir);
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'localhost'], $key), null, $key, 1), $crt);
openssl_pkey_export($key, $pem);
file_put_contents("{$dir}/server.pem", $crt . $pem);

// Connects as a client would, reads the reply line, then calls EnableCrypto()
function starttls(string $dir, string $reply): ?string
{
	$port = 42000 + random_int(0, 2999);
	$ready = "{$dir}/ready-{$port}";
	$proc = proc_open([PHP_BINARY, __FILE__, 'server', $port, json_encode($reply), "{$dir}/server.pem", $ready], [], $pipes);
	for ($i = 0; !is_file($ready) && $i < 500; ++$i) usleep(10000);
	$socket = stream_socket_client("tcp://127.0.0.1:{$port}", $e, $es, 5, STREAM_CLIENT_CONNECT,
		stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]));
	usleep(200000);
	fgets($socket);

	$client = new \MailSo\Imap\ImapClient;
	(new ReflectionProperty(\MailSo\Net\NetClient::class, 'rConnect'))->setValue($client, $socket);
	try {
		$client->EnableCrypto();
		$line = fgets($socket);
	} catch (\MailSo\RuntimeException $e) {
		$line = null;
	}
	fclose($socket);
	proc_close($proc);
	unlink($ready);
	return $line;
}

// The reply alone: TLS starts, the first line is the server's
check("* REAL\r\n" === starttls($dir, "A1 OK Begin TLS\r\n"), 'TLS did not start after a plain reply');
// With a line appended before TLS: refused
check(null === starttls($dir, "A1 OK Begin TLS\r\n* INJECTED\r\n"), 'data before TLS was not refused');

unlink("{$dir}/server.pem");
rmdir($dir);
echo "ok\n";
