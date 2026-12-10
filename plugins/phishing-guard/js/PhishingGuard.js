(rl => {

	const
		config = () => rl.settings.get('Plugins')?.['phishing-guard'] || {},
		t = (key, params) => rl.i18n('PHISHING_GUARD/' + key, params),

		hostOf = url => {
			try {
				return new URL(url).hostname.toLowerCase().replace(/^www\./, '');
			} catch (e) {
				return '';
			}
		},
		domainOf = email => (email || '').toLowerCase().replace(/^.*@/, ''),

		// Without the public suffix list, "the same site" is one host equal to
		// or under the other: mail.example.com and example.com are, example.com
		// and example.org are not
		sameSite = (a, b) => a === b || a.endsWith('.' + b) || b.endsWith('.' + a),

		// The label a person reads as the name: paypal in www.paypal.co.uk is
		// not found this way, paypal in paypal.com is
		nameOf = domain => {
			const labels = domain.split('.');
			return labels[labels.length - 2] || domain;
		},

		distance = (a, b) => {
			let prev = Array.from({ length: b.length + 1 }, (v, i) => i);
			for (let i = 1; i <= a.length; ++i) {
				const row = [i];
				for (let j = 1; j <= b.length; ++j) {
					row[j] = Math.min(prev[j] + 1, row[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
				}
				prev = row;
			}
			return prev[b.length];
		},

		/**
		 * A domain made to be read as one of ours: the same name under another
		 * ending (example.co for example.com), or one or two letters off
		 * (examp1e.com). Short names are left alone, too much is near them.
		 */
		looksLike = (domain, own) => {
			if (sameSite(domain, own)) {
				return false;
			}
			const name = nameOf(domain), ownName = nameOf(own);
			return 4 <= ownName.length
				&& (name === ownName || distance(name, ownName) <= (6 < ownName.length ? 2 : 1));
		},

		// Endings that are real TLDs but in link text are mostly file names:
		// SECURITY.md, setup.py
		fileEndings = /\.(md|py|sh|rs|zip|mov)$/i,

		// Text that a reader takes for an address: example.com, www.example.com/x
		// or https://example.com. Returns its host, or ''.
		textHost = text => {
			const match = text.trim().replace(/[.,;:!?)\]]+$/, '')
				.match(/^(https?:\/\/)?((?:[a-z0-9¡-￿-]+\.)+[a-z¡-￿]{2,})(?:[:/?#]\S*)?$/i);
			return match && (match[1] || /^www\./i.test(match[2]) || !fileEndings.test(match[2]))
				? hostOf('http://' + match[2])
				: '';
		},

		isIp = host => /^\d{1,3}(\.\d{1,3}){3}$/.test(host) || host.startsWith('['),

		// A router or printer mailing its own address in the home network:
		// 10/8, 127/8, 169.254/16, 172.16/12, 192.168/16, and IPv6 loopback,
		// link-local and unique local
		isPrivateIp = host => /^(10|127)\./.test(host)
			|| /^169\.254\./.test(host)
			|| /^172\.(1[6-9]|2\d|3[01])\./.test(host)
			|| /^192\.168\./.test(host)
			|| /^\[(::1|f[cd][0-9a-f]*:|fe[89ab][0-9a-f]*:)/i.test(host),

		ownDomains = () => {
			const domains = new Set;
			[rl.settings.get('Email'), rl.settings.get('mainEmail')].forEach(email => email && domains.add(domainOf(email)));
			return [...domains].filter(Boolean);
		},

		analyze = (message, model) => {
			const warnings = [],
				warn = (level, key, params) => warnings.push({ level: level, text: t(key, params) }),
				from = message.from[0],
				fromDomain = domainOf(from?.email),
				own = ownDomains(),
				shorteners = new Set(config().shorteners || []),
				mailers = config().mailers || [],
				// Newsletter services send every link through their own host to
				// count clicks. Phishers use them too, so a mismatch through one
				// is still told, one level lower.
				viaMailer = host => mailers.some(mailer => host === mailer || host.endsWith('.' + mailer)),
				short = new Map;

			if (from) {
				// "PayPal <service@paypal.com>" as the name of some other address
				const named = (from.name || '').match(/[^\s<>"'@]+@[^\s<>"'@]+\.[a-z]{2,}/i)?.[0];
				if (named && named.toLowerCase() !== from.email.toLowerCase()) {
					warn('high', 'NAME_HIDES_ADDRESS', { NAMED: named, EMAIL: from.email });
				}
				if (fromDomain.includes('xn--')) {
					warn('high', 'SENDER_PUNYCODE', { DOMAIN: fromDomain });
				}
				own.forEach(domain => looksLike(fromDomain, domain)
					&& warn('high', 'SENDER_LOOKALIKE', { DOMAIN: fromDomain, OWN: domain }));

				const replyTo = message.replyTo[0];
				if (replyTo && !sameSite(domainOf(replyTo.email), fromDomain)) {
					warn('medium', 'REPLY_TO_ELSEWHERE', { REPLY_TO: replyTo.email, EMAIL: from.email });
				}
			}

			if ('fail' === message.dmarc?.[0]?.[0]) {
				warn('high', 'DMARC_FAIL', { DOMAIN: fromDomain });
			}

			let punycode = 0, ips = 0;
			const mismatches = [];
			message.body?.querySelectorAll('a[href]').forEach(a => {
				const href = a.href;
				if (!/^https?:/i.test(href)) {
					return;
				}
				const host = hostOf(href),
					shown = textHost(a.textContent);
				shown && host && !sameSite(shown, host) && mismatches.push({
					level: viaMailer(host) ? 'medium' : 'high',
					params: { SHOWN: shown, HOST: host }
				});
				host.includes('xn--') && ++punycode;
				isIp(host) && !isPrivateIp(host) && ++ips;
				shorteners.has(host) && !short.has(href) && short.set(href, new ShortLink(href));
			});
			// The high ones first, so none hides behind "and more"
			mismatches.sort((a, b) => (b.level === 'high') - (a.level === 'high'));
			mismatches.slice(0, 3).forEach(m => warn(m.level, 'LINK_MISMATCH', m.params));
			3 < mismatches.length && warn(mismatches.slice(3).some(m => 'high' === m.level) ? 'high' : 'medium',
				'LINK_MISMATCH_MORE', { COUNT: mismatches.length - 3 });
			punycode && warn('medium', 'LINK_PUNYCODE', { COUNT: punycode });
			ips && warn('medium', 'LINK_IP', { COUNT: ips });

			model.warnings(warnings);
			model.high(warnings.some(warning => 'high' === warning.level));
			model.shortLinks([...short.values()]);
		};

	class ShortLink {
		constructor(url) {
			this.url = url;
			this.busy = ko.observable(false);
			this.result = ko.observable('');
			this.error = ko.observable('');
		}

		check() {
			this.busy(true);
			this.error('');
			rl.pluginRemoteRequest((iError, data) => {
				this.busy(false);
				const result = data?.Result;
				if (iError || !result) {
					this.error(t('CHECK_FAILED'));
				} else if (result.final && result.final !== this.url) {
					this.result(result.final);
				} else if (result.final) {
					this.error(t('CHECK_NO_REDIRECT', { STATUS: result.status }));
				} else if (300 <= result.status && 400 > result.status) {
					this.error(t('CHECK_UNSETTLED', { URL: result.last }));
				} else {
					// Refused, unreachable, or a hop to an address it may not ask
					this.error(t('CHECK_FAILED'));
				}
			}, 'PhishingGuardUnshorten', { url: this.url });
		}
	}

	rl.addToSlot('messageView.beforeBody', 'PhishingGuard', view => {
		const model = {
			warnings: ko.observableArray(),
			high: ko.observable(false),
			shortLinks: ko.observableArray(),
			canUnshorten: !!config().unshorten,
			// Bound as text: data-i18n is only filled in when a view first
			// shows, and this renders later
			t: t
		};
		let timer, sub;
		const run = message => {
			clearTimeout(timer);
			model.warnings([]);
			model.shortLinks([]);
			// The body is filled when the message is shown, which can be just
			// after the view learns of it
			message && (timer = setTimeout(() => analyze(message, model), 50));
		};
		view.message.subscribe(message => {
			sub?.dispose();
			// Switching between HTML and plain text renders other links
			sub = message?.isHtml?.subscribe(() => run(message));
			run(message);
		});
		return model;
	});

})(window.rl);
