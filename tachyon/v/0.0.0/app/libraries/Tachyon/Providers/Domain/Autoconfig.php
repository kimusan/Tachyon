<?php
/**
 * https://datatracker.ietf.org/doc/draft-bucksch-autoconfig/
 */

namespace Tachyon\Providers\Domain;

abstract class Autoconfig
{
	// Set while discover() runs with $bPublicOnly, see fetch()
	private static bool $bPublicOnly = false;

	/**
	 * With $bPublicOnly, for addresses anyone can type on the login form rather
	 * than an admin, the lookups go to public addresses only, and the mail
	 * servers found have to be on public addresses too (publicServers()).
	 */
	public static function discover(string $emailaddress, bool $bPublicOnly = false) : ?array
	{
//		$emailaddress = \Tachyon\Util\IDN::emailToAscii($emailaddress);
		$domain = \MailSo\Base\Utils::getEmailAddressDomain($emailaddress);
//		$domain = \Tachyon\Util\IDN::toAscii($domain);
		$domain = \strtolower((string) \idn_to_ascii($domain));
		if (!\strlen($domain)) {
			return null;
		}
		static::$bPublicOnly = $bPublicOnly;
		try {
			$result =
				// First try autoconfig
				static::resolve($domain, $emailaddress)
				// Else try MX, but it is mostly useless
//				?: static::mx($domain, $emailaddress)
				// Else try Microsoft autodiscover
				?: static::autodiscover($domain)
				// Else try DNS SRV
				?: static::srv($domain);
		} finally {
			static::$bPublicOnly = false;
		}
		if ($result && $bPublicOnly && !static::publicServers($result)) {
			\Tachyon\Util\Log::warning('Autoconfig', "{$domain}: the mail servers found are not all on public addresses, ignored");
			return null;
		}
		return $result;
	}

	/**
	 * Whether every IMAP and SMTP server in a discover() result is a host name
	 * or address with a valid port, and resolves to public addresses only.
	 * Mail servers on the server's own network would otherwise get Tachyon's
	 * connections and protocol lines for each login to the domain.
	 */
	public static function publicServers(array $result) : bool
	{
		$servers = \array_merge(
			\array_values((array) ($result['incomingServer'] ?? [])),
			\array_values((array) ($result['outgoingServer'] ?? []))
		);
		foreach ($servers as $server) {
			$host = $server['hostname'] ?? null;
			$port = $server['port'] ?? null;
			if (!\is_string($host) || !(\is_int($port) || (\is_string($port) && \ctype_digit($port)))
			 || 1 > (int) $port || 65535 < (int) $port
			) {
				return false;
			}
			$ip = \filter_var($host, FILTER_VALIDATE_IP);
			if (!$ip && !\filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
				return false;
			}
			$uri = 'https://' . ($ip && \str_contains($host, ':') ? "[{$host}]" : $host) . '/';
			if (null === \Tachyon\Util\HTTP\Request::PublicAddresses($uri)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The body of a 200 answer, or null. Certificates are checked, and
	 * redirects followed only on the same host (a few, for http to https or
	 * a moved path). With $bPublicOnly, only public addresses are contacted,
	 * pinned to the ones checked, and only over https: what is found is saved
	 * for every user of the domain, so it must not come from whoever is on the
	 * network path.
	 */
	private static function fetch(string $url, ?string $body = null) : ?string
	{
		if (static::$bPublicOnly && !\str_starts_with($url, 'https://')) {
			return null;
		}
		try {
			$oHTTP = \Tachyon\Util\HTTP\Request::factory();
			$oHTTP->timeout = 5;
			$oHTTP->max_redirects = 0;
			$oHTTP->max_response_kb = 256;
			$oHTTP->verify_peer = true;
			$oHTTP->block_private_ips = static::$bPublicOnly;
			$host = \strtolower((string) \parse_url($url, PHP_URL_HOST));
			for ($i = 0; $i < 4; ++$i) {
				$oResponse = null === $body
					? $oHTTP->doRequest('GET', $url)
					: $oHTTP->doRequest('POST', $url, $body, ['Content-Type: application/xml']);
				if (!$oResponse) {
					return null;
				}
				$status = (int) $oResponse->status;
				if (200 === $status) {
					return (string) $oResponse->body;
				}
				$location = \in_array($status, [301, 302, 303, 307, 308]) ? $oResponse->getRedirectLocation() : '';
				if (!$location || \strtolower((string) \parse_url($location, PHP_URL_HOST)) !== $host
				 || (static::$bPublicOnly && !\str_starts_with($location, 'https://'))
				) {
					return null;
				}
				$url = $location;
			}
		} catch (\Throwable $e) {
		}
		return null;
	}

	private static function resolve(string $domain, string $emailaddress) : ?array
	{
		$emailaddress = \urlencode($emailaddress);
		foreach ([
			// Mail provider https://www.ietf.org/archive/id/draft-bucksch-autoconfig-02.html#section-4.1
			"https://autoconfig.{$domain}/.well-known/mail-v1.xml?emailaddress={$emailaddress}",
			"https://{$domain}/.well-known/autoconfig/mail/config-v1.1.xml",
			"http://autoconfig.{$domain}/mail/config-v1.1.xml",
			// Central database https://www.ietf.org/archive/id/draft-bucksch-autoconfig-02.html#section-4.2
			"https://autoconfig.thunderbird.net/v1.1/{$domain}"
		] as $url) {
			$data = static::fetch($url);
			if ($data && \str_contains($data, '<clientConfig')) {
				$data = \json_decode(
					\json_encode(
						\simplexml_load_string($data, 'SimpleXMLElement', \LIBXML_NOCDATA)
					), true);
				if (!empty($data['emailProvider'])) {
					$data = $data['emailProvider'];
					unset($data['documentation']);
					$data['incomingServer'] = \array_filter(
						isset($data['incomingServer'][0]) ? $data['incomingServer'] : [$data['incomingServer']],
						fn($data) => 'imap' === $data['@attributes']['type']
					);
					$data['outgoingServer'] = \array_filter(
						isset($data['outgoingServer'][0]) ? $data['outgoingServer'] : [$data['outgoingServer']],
						fn($data) => 'smtp' === $data['@attributes']['type']
					);
					$data['canonical'] = $url;
					return $data;
				}
			}
		}
		return null;
	}

	private static function publicsuffixes() : array
	{
		$oCache = \Tachyon\Api::Actions()->Cacher();
		$list = $oCache->Get('public_suffix_list');
		if ($list) {
			$list = \json_decode($list, true);
			if ($list[1] < \time()) {
				$list = null;
			} else {
				$list = $list[0];
			}
		}
		if (null === $list) {
			$list = [];
			$data = \file_get_contents('https://publicsuffix.org/list/public_suffix_list.dat');
			if ($data) {
				$list = \array_filter(
					\explode("\n", $data),
					fn($text) => \strlen($text) && '/' !== $text[0] && '*' !== $text[0] && \substr_count($text, '.')
				);
			}
			// Don't lookup for 24 hours
			$oCache->Set('public_suffix_list', \json_encode([$list, time() + 86400]));
		}
		return $list ?: [];
	}

	/**
	 * https://www.ietf.org/archive/id/draft-bucksch-autoconfig-02.html#section-4.3
	 */
	private static function mx(string $domain, string $emailaddress) : ?array
	{
		$suffixes = static::publicsuffixes();
		foreach (\Tachyon\Util\DNS::MX($domain) as $hostname) {
			// Extract only the second-level domain from the MX hostname
			$mxbasedomain = \explode('.', $hostname);
			$i = -2;
			while (\in_array(\implode('.', \array_slice($mxbasedomain, $i)), $suffixes)) {
				--$i;
			}
			$mxbasedomain = \implode('.', \array_slice($mxbasedomain, $i));
			if ($mxbasedomain) {
				$mxfulldomain = $mxbasedomain;
				if (\substr_count($hostname, '.') > \substr_count($mxbasedomain, '.')) {
					// Remove the first component from the MX hostname
					$mxfulldomain = \explode('.', $hostname, 2)[1];
				}
				$hostnames[$mxfulldomain] = $mxbasedomain;
			}
		}
		foreach ($hostnames as $mxfulldomain => $mxbasedomain) {
			if ($domain != $mxfulldomain) {
				$autoconfig = static::resolve($mxfulldomain, $emailaddress);
				if (!$autoconfig && $mxfulldomain != $mxbasedomain && $domain != $mxbasedomain) {
					$autoconfig = static::resolve($mxbasedomain, $emailaddress);
				}
				if ($autoconfig) {
					return $autoconfig;
				}
			}
		}
	}

	/**
	 * https://datatracker.ietf.org/doc/html/rfc6186
	 * https://datatracker.ietf.org/doc/html/rfc8314
	 */
	private static function srv(string $domain) : ?array
	{
		$srv = \Tachyon\Util\DNS::SRV('_submissions._tcp.'.$domain);
		if (empty($srv[0]['target'])) {
			$srv = \Tachyon\Util\DNS::SRV('_submission._tcp.'.$domain);
		}
		if (!empty($srv[0]['target'])) {
			$result = [
				'incomingServer' => [],
				'outgoingServer' => [
					'hostname' => $srv[0]['target'],
					'port' => $srv[0]['port'],
					'socketType' => (587 == $srv[0]['port']) ? 'STARTTLS' : (465 == $srv[0]['port'] ? 'SSL' : ''),
					'authentication' => 'password-cleartext',
					'username' => '%EMAILADDRESS%'
				]
			];
			$srv = \Tachyon\Util\DNS::SRV('_imaps._tcp.'.$domain);
			if (empty($srv[0]['target'])) {
				$srv = \Tachyon\Util\DNS::SRV('_imap._tcp.'.$domain);
			}
			if (!empty($srv[0]['target'])) {
				$result['incomingServer'][] = [
					'hostname' => $srv[0]['target'],
					'port' => $srv[0]['port'],
					'socketType' => 993 == $srv[0]['port'] ? 'SSL' : '',
					'authentication' => 'password-cleartext',
					'username' => '%EMAILADDRESS%'
				];
				return $result;
			}
		}
		return null;
	}

	/**
	 * This is Microsoft
	 * https://learn.microsoft.com/en-us/exchange/client-developer/web-service-reference/pox-autodiscover-web-service-reference-for-exchange
	 */
	private static function autodiscover(string $domain) : ?array
	{
		foreach (\Tachyon\Util\DNS::SRV("_autodiscover._tcp.{$domain}") as $record) {
			if (443 == $record['port']) {
				$result = static::autodiscover_resolve("https://{$record['target']}", $domain);
			} else if (80 == $record['port']) {
				$result = static::autodiscover_resolve("http://{$record['target']}", $domain);
			} else {
				$result = static::autodiscover_resolve("https://{$record['target']}:{$record['port']}", $domain);
			}
			if ($result) {
				return $result;
			}
		}
		foreach ([
			"https://{$domain}",
			"https://autodiscover.{$domain}",
			"http://autodiscover.{$domain}"
		] as $host) {
			$result = static::autodiscover_resolve($host, $domain);
			if ($result) {
				return $result;
			}
		}
		return null;
	}

	private static function autodiscover_resolve(string $host, string $domain) : ?array
	{
		$email = "autodiscover@{$domain}";
		$request = '<?xml version="1.0" encoding="utf-8" ?>
		<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/requestschema/2006">
			<Request>
				<AcceptableResponseSchema>http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a</AcceptableResponseSchema>
				<EMailAddress>'.$email.'</EMailAddress>
			</Request>
		</Autodiscover>';
		$url = "{$host}/autodiscover/autodiscover.xml";
		$xml = static::fetch($url, $request);
		if ($xml) {
			$data = \json_decode(
				\json_encode(
					\simplexml_load_string($xml, 'SimpleXMLElement', \LIBXML_NOCDATA)
				), true);
			if (!empty($data['Response']['Account']['Protocol']) && 'email' === $data['Response']['Account']['AccountType']) {
				$result = [
					'incomingServer' => [],
					'outgoingServer' => []
				];
				foreach ($data['Response']['Account']['Protocol'] as $entry) {
					if ('IMAP' === $entry['Type']) {
						$result['incomingServer'][] = [
							'hostname' => $entry['Server'],
							'port' => $entry['Port'],
							'socketType' => ('on' === $entry['SSL']) ? (993 == $entry['Port'] ? 'SSL' : 'STARTTLS') : '',
							'authentication' => 'password-cleartext',
							'username' => ($entry['LoginName'] === $email) ? '%EMAILADDRESS%' : ''
						];
					} else if ('SMTP' === $entry['Type']) {
						$result['outgoingServer'][] = [
							'hostname' => $entry['Server'],
							'port' => $entry['Port'],
							'socketType' => (587 == $entry['Port']) ? 'STARTTLS' : ('on' === $entry['SSL'] ? 'SSL' : ''),
							'authentication' => 'password-cleartext',
							'username' => ($entry['LoginName'] === $email) ? '%EMAILADDRESS%' : ''
						];
					}
				}
				$result['canonical'] = $url;
				return $result;
			}
		}
		return null;
	}

}
