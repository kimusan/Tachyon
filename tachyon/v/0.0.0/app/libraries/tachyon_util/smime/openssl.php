<?php

namespace Tachyon\Util\SMime;

use Tachyon\Util\File\Temporary;

/**
 * PHP 8.3.0 PKCS7_NOOLDMIMETYPE
 */

class OpenSSL
{
	private string $homedir;
	private array $headers = [];
	private int $flags = 0;
	private int $cipher_algo = \OPENSSL_CIPHER_AES_128_CBC; // \OPENSSL_CIPHER_AES_256_CBC
	private ?string $untrusted_certificates_filename = null;
	// CA files and directories for signer certificates; PHP adds openssl's
	// default file when none is given, and its default directory likewise
	private array $cainfo = [];

	// Used for sign and decrypt
	private $certificate; // OpenSSLCertificate|array|string
	private $privateKey; // OpenSSLAsymmetricKey|OpenSSLCertificate|array|string

	function __construct(string $homedir)
	{
		$this->homedir = $homedir;
	}

	/**
	 * Keys and certificates come from the client and from identities.
	 * openssl_pkey_get_private(), openssl_x509_read() and the pkcs7 functions
	 * read a string that starts with "file://" from disk instead, so a user
	 * could load, and export, any PEM key the web server can read. Only inline
	 * data is taken.
	 */
	public static function inline(/*string|\Stringable|OpenSSLCertificate|OpenSSLAsymmetricKey*/ $value)
	{
		if ($value instanceof \OpenSSLCertificate || $value instanceof \OpenSSLAsymmetricKey) {
			return $value;
		}
		$value = (string) $value;
		if (0 === \strncasecmp($value, 'file://', 7)) {
			throw new \RuntimeException('OpenSSL: keys and certificates are only taken inline, not as file://');
		}
		return $value;
	}

	public function getCertificate(string $filename)/* : string*/
	{
		return \file_get_contents("{$this->homedir}/{$filename}");
	}

	/**
	 * The id and file name of a certificate. It used to be the
	 * subjectKeyIdentifier, which openssl_x509_parse() returns as raw bytes
	 * when it does not decode, so a certificate could name a path such as
	 * ../../other.example/user/.smime/x outside the store.
	 */
	private static function certificateId($certificate) : ?string
	{
		return \openssl_x509_fingerprint($certificate, 'sha256') ?: null;
	}

	public function storeCertificate(string $certificate) : bool
	{
		$x509 = \openssl_x509_read(static::inline($certificate));
		$key = $x509 ? static::certificateId($x509) : null;
		if (!$key) {
			\Tachyon\Util\Log::error('OpenSSL', "parse: " . \openssl_error_string());
			return false;
		}
		$filename = "{$this->homedir}/{$key}.crt";
		if (\file_exists($filename)) {
			\Tachyon\Util\Log::debug('OpenSSL', "certificate {$key} already imported");
		} else {
			\file_put_contents("{$this->homedir}/{$key}.crt", $certificate);
//			\unlink("{$this->homedir}/certificates.json");
			$this->certificates(true);
			\Tachyon\Util\Log::debug('OpenSSL', "certificate {$key} imported");
		}
		return true;
	}

	public function certificates(bool $force = false) : array
	{
		$cacheFile = "{$this->homedir}/certificates.json";
		$result = (!$force && \file_exists($cacheFile))
			? \json_decode(\file_get_contents($cacheFile), true)
			: null;
		if (!\is_array($result)) {
			$keys = [];
			foreach (\glob("{$this->homedir}/*.key") as $file) {
				$data = \file_get_contents($file);
				// Can't check ENCRYPTED PRIVATE KEY
				if (\str_contains($data, '-----BEGIN PRIVATE KEY-----')) {
					$keys[] = [\basename($file), $data];
				}
			}
			$result = [];
			foreach (\glob("{$this->homedir}/*.crt") as $file) {
				$filename = \basename($file);
				$certificate = \file_get_contents($file);
				// Stored before file:// was refused: would be read from disk
				$data = \strncasecmp($certificate, 'file://', 7) ? \openssl_x509_parse($certificate) : false;
				if ($data) {
					// Files named by the old scheme are renamed once
					$key = static::certificateId($certificate);
					if ("{$key}.crt" != $filename && \rename("{$this->homedir}/{$filename}", "{$this->homedir}/{$key}.crt")) {
						$filename = "{$key}.crt";
					}
//					Use $data['extensions']['authorityKeyIdentifier'] to bundle parent certificate
					$short = [
						'file' => $filename,
						'id' => $key,
						'CN' => $data['subject']['CN'],
						'emailAddress' => $data['subject']['emailAddress'],
//						'validTo' => \gmdate('Y-m-d\\TH:i:s\\Z', $data['validTo_time_t']),
						'validTo_time_t' => $data['validTo_time_t'],
						'smimesign' => false,
						'smimeencrypt' => false,
						'privateKey' => null // not found or encrypted
					];
					foreach ($data['purposes'] as $purpose) {
						if ('smimesign' === $purpose[2] || 'smimeencrypt' === $purpose[2]) {
							// [general availability, tested purpose]
							$short[$purpose[2]] = $purpose[0] || $purpose[1];
						}
					}
					foreach ($keys as $key) {
						if (\openssl_x509_check_private_key($certificate, $key[1])) {
							$short['privateKey'] = $key[0];
							break;
						}
					}
					$result[] = $short;
				} else {
					\Tachyon\Util\Log::error('OpenSSL', "parse({$file}): " . \openssl_error_string());
				}
			}
			\file_put_contents($cacheFile, \json_encode($result));
		}

		return $result;
	}

	public function privateKeys() : array
	{
//		\glob("{$this->homedir}/*.key");
	}

	public static function isSupported() : bool
	{
		return \defined('PKCS7_DETACHED');
	}

	public function setCaInfo(array $cainfo) : void
	{
		$this->cainfo = \array_values(\array_filter($cainfo, 'strlen'));
	}

	/**
	 * The addresses a certificate is issued to: subject emailAddress and
	 * subjectAltName email entries
	 */
	private static function certificateEmails($certificate) : array
	{
		$data = \openssl_x509_parse($certificate) ?: [];
		$emails = (array) ($data['subject']['emailAddress'] ?? []);
		foreach (\explode(',', $data['extensions']['subjectAltName'] ?? '') as $name) {
			$name = \trim($name);
			if (\str_starts_with($name, 'email:')) {
				$emails[] = \substr($name, 6);
			}
		}
		return \array_values(\array_unique($emails));
	}

	public function setCertificate(/*OpenSSLCertificate|string*/$certificate)
	{
		$this->certificate = \openssl_x509_read(static::inline($certificate));
		if (!$this->certificate) {
			throw new \RuntimeException('OpenSSL x509: ' . \openssl_error_string());
		}
		if ($this->privateKey && !\openssl_x509_check_private_key($this->certificate, $this->privateKey)) {
			throw new \RuntimeException('OpenSSL x509: ' . \openssl_error_string());
		}
	}

	public function setPrivateKey(/*OpenSSLAsymmetricKey|string*/$privateKey,
		?\Tachyon\Util\SensitiveString $passphrase = null
	) : void
	{
		$this->privateKey = \openssl_pkey_get_private(static::inline($privateKey), $passphrase);
		if (!$this->privateKey) {
			throw new \RuntimeException('OpenSSL setPrivateKey: ' . \openssl_error_string());
		}
		if ($this->certificate && !\openssl_x509_check_private_key($this->certificate, $this->privateKey)) {
			throw new \RuntimeException('OpenSSL setPrivateKey: ' . \openssl_error_string());
		}
	}

	public function exportPrivateKey(?\Tachyon\Util\SensitiveString $passphrase = null): string
	{
		if (!$this->privateKey) {
			throw new \RuntimeException('OpenSSL exportPrivateKey: key not loaded');
		}
		$options = [
			'encrypt_key' => true,
			'encrypt_key_cipher' => \OPENSSL_CIPHER_AES_256_CBC
		];
		$output = '';
		if (!\openssl_pkey_export($this->privateKey, $output, $passphrase/*, $options*/)) {
			throw new \RuntimeException('OpenSSL exportPrivateKey: ' . \openssl_error_string());
		}
		return $output;
	}

/*
	public function asn1parse(/*string|Temporary* / $input) : ?string
	{
		if (\is_string($input)) {
			$tmp = new Temporary('smimein-');
			if (!$tmp->putContents($input)) {
				return null;
			}
			$input = $tmp;
		}
		`openssl asn1parse -in $input->filename()`
	}
*/
	public function decrypt(/*string|Temporary*/ $input) : ?string
	{
		if (\is_string($input)) {
			$tmp = new Temporary('smimein-');
			if (!$tmp->putContents($input)) {
				return null;
			}
			$input = $tmp;
		}
		$output = new Temporary('smimeout-');
		if (!\openssl_pkcs7_decrypt(
			$input->filename(),
			$output->filename(),
			$this->certificate,
			$this->privateKey
		)) {
			throw new \RuntimeException('OpenSSL decrypt: ' . \openssl_error_string());
		}
		return $output->getContents();
	}

	public function encrypt(/*string|Temporary*/$input, array $certificates) : ?string
	{
		if (\is_string($input)) {
			$tmp = new Temporary('smimein-');
			if (!$tmp->putContents($input)) {
				return null;
			}
			$input = $tmp;
		}
		$certificates = \array_map([static::class, 'inline'], $certificates);
		$output = new Temporary('smimeout-');
		$flags = \defined('PKCS7_NOOLDMIMETYPE') ? \PKCS7_NOOLDMIMETYPE : 0;
		if (!\openssl_pkcs7_encrypt(
			$input->filename(),
			$output->filename(),
			$certificates,
			$this->headers,
			$flags,
			$this->cipher_algo
		)) {
			throw new \RuntimeException('OpenSSL encrypt: ' . \openssl_error_string());
		}

		/**
		 * Only fetch the body part
		 */
		$fp = $output->fopen();
		// Skip headers
		while (\trim(\fgets($fp)));
		// Fetch the body
		$encrypted = '';
		do {
			$line = \fgets($fp);
			if (!\trim($line)) {
				return $encrypted;
			}
			$encrypted .= $line;
		} while (true);

		return $encrypted;
	}

	public function sign(/*string|Temporary*/$input, bool $detached = true)
	{
		if (\is_string($input)) {
			$tmp = new Temporary('smimein-');
			if (!$tmp->putContents($input)) {
				return null;
			}
			$input = $tmp;
		}
		$output = new Temporary('smimeout-');
		if (!\openssl_pkcs7_sign(
			$input->filename(),
			$output->filename(),
			$this->certificate,
			$this->privateKey,
			$this->headers,
			$detached ? \PKCS7_DETACHED | \PKCS7_BINARY : 0, // | PKCS7_NOCERTS | PKCS7_NOATTR
			$this->untrusted_certificates_filename
		)) {
			throw new \RuntimeException('OpenSSL sign: ' . \openssl_error_string());
		}

		/**
		 * Only fetch the signed body part
		 */
		$fp = $output->fopen();
		while (!\feof($fp)) {
			$line = \fgets($fp);
			if (($detached && \str_contains($line, 'Content-Type: application/x-pkcs7-signature'))
			 || (!$detached && \str_contains($line, 'Content-Type: application/x-pkcs7-mime'))
			) {
				// Skip headers
				while (\trim(\fgets($fp)));
				// Fetch the body
				$signature = '';
				do {
					$line = \fgets($fp);
					if (!\trim($line)) {
						return $signature;
					}
					$signature .= $line;
				} while (true);
			}
		}

		throw new \RuntimeException('OpenSSL sign: failed to find p7s');
	}

	/**
	 * $opaque = true, when the message is not detached
	 */
	public function verify(/*string|Temporary*/$input, ?string $signers_certificates_filename = null, bool $opaque = false)
	{
		if (\is_string($input)) {
			$tmp = new Temporary('smimein-');
			if (!$tmp->putContents($input)) {
				return null;
			}
			$opaque |= \str_contains($input, 'application/pkcs7-mime') || \str_contains($input, 'application/x-pkcs7-mime');
			$input = $tmp;
		}
		// First pass extracts the content and nothing else: PKCS7_NOSIGS skips the
		// signature check, so a message with a broken signature can still be read.
		$output = $opaque ? new Temporary('smimeout-') : null;
		if (true !== \openssl_pkcs7_verify(
			$input->filename(),
			\PKCS7_NOVERIFY | \PKCS7_NOCHAIN | \PKCS7_NOSIGS,
			$signers_certificates_filename ?: null,
			$ca_info = [],
			$this->untrusted_certificates_filename,
			$output ? $output->filename() : null,
			$output_filename = null
		)) {
			throw new \RuntimeException('OpenSSL verify: ' . \openssl_error_string());
		}
		// Second pass is the verdict. It used to be the first pass returning true,
		// which with PKCS7_NOSIGS it does for any well-formed message, so altered
		// or forged content was reported as validly signed. This checks the
		// signature against the signer certificate in the message, and writes
		// that certificate out. PKCS7_NOVERIFY: anyone can make a certificate
		// for any address, so 'success' only means the content is what the
		// certificate holder signed.
		$signers = new Temporary('smimesigner-');
		$verified = true === \openssl_pkcs7_verify(
			$input->filename(),
			\PKCS7_NOVERIFY,
			$signers->filename(),
			[],
			$this->untrusted_certificates_filename
		);
		$certificates = [];
		$verified && \preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s',
			(string) $signers->getContents(), $certificates);
		$certificates = $certificates[0] ?? [];
		// Whether the certificate is to be believed: it chains to a CA, or the
		// user has it in their store
		$trust = '';
		if ($certificates && true === \openssl_pkcs7_verify(
			$input->filename(), 0, null, $this->cainfo, $this->untrusted_certificates_filename
		)) {
			$trust = 'ca';
		} else if ($certificates && $this->homedir) {
			$stored = \array_column($this->certificates(), 'id');
			foreach ($certificates as $certificate) {
				\in_array(static::certificateId($certificate), $stored, true) && $trust = 'store';
			}
		}
		$emails = [];
		foreach ($certificates as $certificate) {
			$emails = \array_merge($emails, static::certificateEmails($certificate));
		}
		return [
			'body' => $output ? $output->getContents() : null,
			'success' => $verified,
			// 'ca' or 'store', or '' when nothing vouches for the certificate
			'trust' => $trust,
			// The addresses the signer's certificate is issued to, for the client
			// to compare with From
			'signers' => \array_values(\array_unique($emails)),
			'signerCertificates' => $certificates
		];
	}
}
