<?php

/**
 * Warnings in the message view for the usual phishing tricks, and a way to see
 * where a short link leads without opening it (#233).
 *
 * The checks run in the browser on the message as it is shown. The server only
 * unshortens, and only when the reader asks: following a short link tells the
 * service it was followed, and it must not become a way to make this server
 * fetch whatever a message names. So the first URL has to be on a known short
 * link host, every hop passes the private address check, and only the final
 * URL comes back, never a body.
 */
class PhishingGuardPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME     = 'Phishing Guard',
		AUTHOR   = 'Tachyon',
		URL      = 'https://github.com/kimusan/Tachyon',
		VERSION  = '0.2',
		RELEASE  = '2026-12-10',
		REQUIRED = '4.8.0',
		CATEGORY = 'Security',
		LICENSE  = 'MIT',
		DESCRIPTION = 'Warns about links and senders that pretend to be something else, and shows where short links lead';

	const
		SHORTENERS = 'bit.ly, bitly.com, t.co, tinyurl.com, ow.ly, buff.ly, is.gd, v.gd, goo.gl, rb.gy, '
			. 'cutt.ly, shorturl.at, t.ly, tiny.cc, rebrand.ly, s.id, lnkd.in, bit.do, shorte.st, short.io, '
			. 'tiny.one, clck.ru, qr.ae, trib.al, dlvr.it',
		MAILERS = 'list-manage.com, mailchimp.com, mandrillapp.com, sendibt2.com, sendibt3.com, sendibm1.com, '
			. 'tsp1-brevo.net, sendinblue.com, brevo.com, mjt.lu, sendgrid.net, mailgun.org, rs6.net, '
			. 'hubspotlinks.com, klclick.com, mlsend.com, mlclick.com, createsend1.com, cmail19.com, cmail20.com, '
			. 'convertkit-mail.com, awstrack.me',
		MAX_HOPS = 6;

	public function Init() : void
	{
		$this->UseLangs(true);
		$this->addJs('js/PhishingGuard.js');
		$this->addCss('css/phishing-guard.css');
		$this->addTemplate('templates/PhishingGuard.html');
		$this->addJsonHook('PhishingGuardUnshorten', 'DoUnshorten');
	}

	protected function configMapping() : array
	{
		return array(
			\Tachyon\Plugins\Property::NewInstance('unshorten')
				->SetLabel('Offer to unshorten links')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::BOOL)
				->SetDefaultValue(true)
				->SetDescription('The server asks the short link service where a link leads, only when the reader clicks. The service sees this server ask, and may count it as a visit.'),
			\Tachyon\Plugins\Property::NewInstance('shorteners')
				->SetLabel('Short link hosts')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDefaultValue(static::SHORTENERS)
				->SetDescription('Separated by commas or new lines. Only links on these hosts are offered for unshortening.'),
			\Tachyon\Plugins\Property::NewInstance('mailers')
				->SetLabel('Newsletter service hosts')
				->SetType(\Tachyon\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDefaultValue(static::MAILERS)
				->SetDescription('Separated by commas or new lines. A link that shows one domain but goes through one of these (or a host under it) for click counting gets the lower warning level.')
		);
	}

	public function FilterAppDataPluginSection(bool $bAdmin, bool $bAuth, array &$aConfig) : void
	{
		$aConfig = (!$bAdmin && $bAuth)
			? array(
				'unshorten' => $this->Config()->Get('plugin', 'unshorten', true) ? 1 : 0,
				'shorteners' => $this->hostList('shorteners', static::SHORTENERS),
				'mailers' => $this->hostList('mailers', static::MAILERS)
			)
			: array();
	}

	private function hostList(string $sName, string $sDefault) : array
	{
		$sList = (string) $this->Config()->Get('plugin', $sName, $sDefault);
		return \array_values(\array_unique(\array_filter(\array_map(
			fn($sHost) => \preg_replace('/^www\./', '', \strtolower(\trim($sHost))),
			\preg_split('/[\s,;]+/', $sList)
		))));
	}

	/**
	 * Follows the redirects of one short link and answers where it ends.
	 * Answers false for anything it will not try.
	 */
	public function DoUnshorten()
	{
		// Plugin JSON actions run without a login check of their own
		$this->Manager()->Actions()->getAccountFromToken();

		$sUrl = \trim((string) $this->jsonParam('url', ''));
		$sHost = \preg_replace('/^www\./', '', \strtolower((string) \parse_url($sUrl, PHP_URL_HOST)));
		if (!$this->Config()->Get('plugin', 'unshorten', true)
		 || !\preg_match('#^https?://#i', $sUrl)
		 || !\in_array($sHost, $this->hostList('shorteners', static::SHORTENERS), true)
		) {
			return $this->jsonResponse(__FUNCTION__, false);
		}

		$aHops = array();
		$sFinal = '';
		$iStatus = 0;
		try {
			for ($i = 0; $i < static::MAX_HOPS; ++$i) {
				$oHTTP = \Tachyon\Util\HTTP\Request::factory();
				$oHTTP->timeout = 5;
				$oHTTP->max_redirects = 0;
				$oHTTP->max_response_kb = 64;
				// Each hop: the next URL comes from whoever answered the last
				$oHTTP->block_private_ips = true;
				$oResponse = $oHTTP->doRequest('HEAD', $sUrl);
				if ($oResponse && \in_array($oResponse->status, array(403, 405, 501))) {
					// Some refuse HEAD
					$oResponse = $oHTTP->doRequest('GET', $sUrl);
				}
				if (!$oResponse) {
					break;
				}
				$iStatus = (int) $oResponse->status;
				$sNext = \in_array($oResponse->status, array(301, 302, 303, 307, 308))
					? $oResponse->getRedirectLocation()
					: null;
				if (!$sNext || !\preg_match('#^https?://#i', $sNext)) {
					$sFinal = $sUrl;
					break;
				}
				$aHops[] = $sNext;
				$sUrl = $sNext;
			}
		} catch (\Throwable $e) {
			\Tachyon\Util\Log::info('PhishingGuard', $e->getMessage());
		}

		return $this->jsonResponse(__FUNCTION__, array(
			// Empty when it did not settle within MAX_HOPS or a hop failed
			'final' => $sFinal,
			'last' => $sUrl,
			'hops' => \count($aHops),
			'status' => $iStatus
		));
	}
}
