import { createElement } from 'Common/Globals';
import { forEachObjectEntry, isArray, pInt } from 'Common/Utils';
import { SettingsUserStore } from 'Stores/User/Settings';

const
	/**
	 * A CSS length in pixels, to spot 1x1 tracking images: '2in' or '1.5em' are
	 * not 2 and 1 pixels. em and rem count at a 16px font, vw and the like at a
	 * 320px viewport; a percentage other than 0, or anything else, as large.
	 */
	cssPixels = value => {
		const m = String(value).trim().toLowerCase().match(/^(-?\d*\.?\d+)\s*([a-z%]*)$/),
			units = { '': 1, px: 1, in: 96, cm: 96 / 2.54, mm: 96 / 25.4, q: 96 / 101.6, pt: 96 / 72, pc: 16,
				em: 16, rem: 16, ex: 8, ch: 8, vw: 3.2, vh: 3.2, vmin: 3.2, vmax: 3.2 },
			n = m ? parseFloat(m[1]) : NaN;
		return isNaN(n) ? Infinity
			: ('%' === m[2] ? (n ? Infinity : 0) : (m[2] in units ? n * units[m[2]] : Infinity));
	},

	tmpl = createElement('template'),

	// Safari 16.4 and newer, Chrome 73, Firefox 101
	cssParses = !!globalThis.CSSStyleSheet?.prototype.replaceSync,

	turndown = new TurndownService(),

	htmlre = /[&<>"']/g,
	httpre = /^(https?:)?\/\//i,
	// A link in a message may only use these; javascript:, data: and the like are dropped
	schemesre = /^(http|https|geo|irc|nntp|mailto|sms|tel|intent|itms-apps|msteams|slack|spotify|steam|zoommtg):/i,
	htmlmap = {
		'&': '&amp;',
		'<': '&lt;',
		'>': '&gt;',
		'"': '&quot;',
		"'": '&#x27;'
	},

	keepTagContent = 'form,button,data', // font

	allowedTags = [
		// Structural Elements:
		'blockquote','br','div','figcaption','figure','h1','h2','h3','h4','h5','h6','hgroup','hr','p','wbr',
		'article','aside','header','footer','main','section',
		'details','summary','nav',
		// List Elements
		'dd','dl','dt','li','ol','ul',
		// Text Formatting Elements
		'a','abbr','address','b','bdi','bdo','cite','code','del','dfn',
		'em','i','ins','kbd','mark','pre','q','rp','rt','ruby','s','samp','small',
		'span','strong','sub','sup','time','u','var',
		// Deprecated by HTML Standard
		'acronym','big','center','dir','font','marquee',
		'nobr','plaintext','rb','rtc','strike','tt',
		// Media Elements
		'img',//'picture','source',
		// Table Elements
		'caption','col','colgroup','table','tbody','td','tfoot','th','thead','tr',
		// Disallowed but converted later
		'style','xmp'
	].join(','),

	nonEmptyTags = [
		'A','B','EM','I','SPAN','STRONG'
	],

	blockquoteSwitcher = () => {
		// A reply chain through iPhone Mail and FairEmail leaves empty quotes
		// behind, and each one became an empty fold
		tmpl.content.querySelectorAll('blockquote').forEach(node =>
			node.textContent.trim()
			|| node.querySelector('img,video,audio,svg,hr,table,iframe,object')
			|| node.remove()
		);
		SettingsUserStore.collapseBlockquotes() &&
//		tmpl.content.querySelectorAll('blockquote').forEach(node => {
		[...tmpl.content.querySelectorAll('blockquote')].reverse().forEach(node => {
			const el = createElement('details', {class:'sm-bq-switcher'});
			el.innerHTML = '<summary>•••</summary>';
			node.replaceWith(el);
			el.append(node);
		});
	},

	replaceWithChildren = node => node.replaceWith(...[...node.childNodes]),

	urlRegExp = /https?:\/\/[^\p{C}\p{Z}]+[^\p{C}\p{Z}.]/gu,
	// eslint-disable-next-line max-len
	email = /(^|\r|\n|\p{C}\p{Z})((?:[^"(),.:;<>@[\]\\\p{C}\p{Z}]+(?:\.[^"(),.:;<>@[\]\\\p{C}\p{Z}]+)*|"(?:\\?[^"\\\p{C}\p{Z}])*")@[^@\p{C}\p{Z}]+[^@\p{C}\p{Z}.])/gui,
	// rfc3966
	tel = /(tel:(\+[0-9().-]+|[0-9*#().-]+(;phone-context=\+[0-9+().-]+)?))/g,

	/**
	 * Addresses that only count opens, never a picture anyone sees, so an image
	 * from one is hidden whatever its size. Paths are kept narrow: a whole host
	 * would also hide the real images some newsletter services serve from it.
	 */
	openTrackers = [
		/email\.microsoftemail\.com\/open/i,
		/github\.com\/notifications\/beacon\//i,
		/\/track\/open/i, // mandrillapp.com list-manage.com
		/google-analytics\.com/i,
		/\/wf\/open\?upn=/i, // SendGrid
		/\/I0\/[0-9a-f]{16}-[0-9a-f]{8}-/i, // Amazon SES (awstrack.me)
		/\.mjt\.lu\/oo\//i, // Mailjet
		/pstmrk\.it\/open/i, // Postmark
		/\/on\.jsp\?/i, // Constant Contact (rs6.net)
		/\/e2t\/(o|to)\//i, // HubSpot
		/t\.hubspotemail\.net/i,
		/convertkit-mail\d?\.com\/o\//i,
		/\/lt\.php\?.*\bl=open/i, // ActiveCampaign
		/openrate\.aweber\.com/i,
		/\.sparkpostmail\d*\.com\/q\//i,
		/\/open\.aspx\?/i, // Salesforce Marketing Cloud (exct.net)
		/sailthru\.com\/trk/i,
		/\/tools\/emails\/open\//i, // Shopify
		/emltrk\.com/i, // Litmus
		/mailtrack\.io\/trace\/mail\/|mltrk\.io\/pixel\//i,
		/mailstat\.us\/tr/i, // Boomerang
		/t\.yesware\.com/i,
		/mailfoogae\.appspot\.com/i, // Streak
		/r\.superhuman\.com/i
	],

	// Strip tracking
	/** TODO: implement other url strippers like from
	 * https://www.bleepingcomputer.com/news/security/new-firefox-privacy-feature-strips-urls-of-tracking-parameters/
	 * https://github.com/newhouse/url-tracking-stripper
	 * https://github.com/svenjacobs/leon
	 * https://maxchadwick.xyz/tracking-query-params-registry/
	 * https://github.com/M66B/FairEmail/blob/master/app/src/main/java/eu/faircode/email/UriHelper.java
	 */
	// eslint-disable-next-line max-len
	stripParams = /^(utm_|ec_|fbclid|mc_eid|mkt_tok|_hsenc|vero_id|oly_enc_id|oly_anon_id|__s|Referrer|mailing|elq|bch|trc|ref|correlation_id|pd_|pf_|email_hash)$/i,
	urlGetParam = (url, name) => new URL(url).searchParams.get(name) || url,
	base64Url = data => atob(data.replace(/_/g,'/').replace(/-/g,'+')),
	decode = decodeURIComponent,
	stripTracking = url => {
		try {
			let nurl = url
				// Copernica
				.replace(/^.+\/(https%253A[^/?&]+).*$/i, (...m) => decode(decode(m[1])))
				.replace(/tracking\.(printabout\.nl[^?]+)\?.*/i, (...m) => m[1])
				.replace(/(zalando\.nl[^?]+)\?.*/i, (...m) => m[1])
				.replace(/^.+(awstrack\.me|redditmail\.com)\/.+(https:%2F%2F[^/]+).*/i, (...m) => decode(m[2]))
				.replace(/^.+(www\.google|safelinks\.protection\.outlook\.com|mailchimp\.com).+url=.+$/i,
					() => urlGetParam(url, 'url'))
				.replace(/^.+click\.godaddy\.com.+$/i, () => urlGetParam(url, 'redir'))
				.replace(/^.+delivery-status\.com.+$/i, () => urlGetParam(url, 'fb'))
				.replace(/^.+go\.dhlparcel\.nl.+\/([A-Za-z0-9_-]+)$/i, (...m) => base64Url(m[1]))
				.replace(/^(.+mopinion\.com.+)\?.*$/i, (...m) => m[1])
				.replace(/^.+sellercentral\.amazon\.com\/nms\/redirect.+$/i, () => base64Url(urlGetParam(url, 'u')))
				.replace(/^.+amazon\.com\/gp\/r\.html.+$/i, () => urlGetParam(url, 'U'))
				// Mandrill
				.replace(/^.+\/track\/click\/.+\?p=.+$/i, () => {
					let d = urlGetParam(url, 'p');
					try {
						d = JSON.parse(base64Url(d));
						if (d?.p) {
							d = JSON.parse(d.p);
						}
					} catch (e) {
						console.error(e);
					}
					return d?.url || url;
				})
				// Remove invalid URL characters
				.replace(/[\s<>]+/gi, '');
			nurl = new URL(nurl);
			let s = nurl.searchParams;
			[...s.keys()].forEach(key => stripParams.test(key) && s.delete(key));
			return nurl.toString();
		} catch (e) {
			console.dir({
				error:e,
				url:url
			});
		}
		return url;
	},

	cleanCSS = source =>
		source.trim()
			.replace(/;\s*-[^;]+/g, '')
			.replace(/^\s*-[^;]+(;|$)/g, '')
			.replace(/white-space[^;]+/g, '')
			// Drop Microsoft Office style properties
//			.replace(/mso-[^:;]+:[^;]+/gi, '')
	,

	// A <style> block skips the remote content consent that style attributes go
	// through, so a url() in it would load without asking: directly when remote
	// images are allowed by the CSP, else relative to this origin through
	// ?/ProxyExternal. A declaration that loads something is dropped, except an
	// inline data:image/ one. The value is the browser's own serialization:
	// escapes are resolved and image-set() strings are url("...") by then.
	cssLoads = value => /\b(?:image|cross-fade|element|src)\s*\(/i.test(value)
		|| (value.match(/url\(/gi) || []).length !== (value.match(/url\("data:image\//gi) || []).length,

	// A var() is never replaced, the message's custom properties are dropped,
	// so its fallback applies, and that fallback is not checked: the longhands
	// of a shorthand that uses one read "" while cssText writes out the whole
	// shorthand, url() and all. Removing those longhands removes the shorthand.
	cssPending = value => !value || /\bvar\s*\(/i.test(value),

	// The selectors of a list, split at the commas outside brackets and strings
	cssSelectors = text => {
		const list = [];
		let depth = 0, quote = '', item = '';
		for (let i = 0; i < text.length; ++i) {
			const c = text[i];
			if ('\\' === c) {
				item += c + (text[++i] || '');
				continue;
			}
			if (quote) {
				quote = c === quote ? '' : quote;
			} else if ('"' === c || "'" === c) {
				quote = c;
			} else if ('(' === c || '[' === c) {
				++depth;
			} else if (')' === c || ']' === c) {
				--depth;
			} else if (',' === c && !depth) {
				list.push(item);
				item = '';
				continue;
			}
			item += c;
		}
		list.push(item);
		return list.map(item => item.trim());
	},

	cssList = () => {
		const css = [];
		// The browser's cssText resolves escapes, so "\3c/style\3e" in a string
		// or attribute selector comes back as "</style>". The <style> element is
		// serialized raw and parsed again, where that ends the block and the rest
		// becomes markup the cleaner never saw. "</" occurs in strings only, and
		// "<\/" is the same string to CSS.
		css.toString = () => css.reduce(
			(ret, tmp) =>
				ret + tmp.selector + ' {\n'
					+ (tmp.type === 'media' ? tmp.subStyles.toString() : tmp.rules)
					+ '}\n'
			,
			''
		).replace(/<\//g, '<\\/');
		/**
		 * Prepends the namespace to every selector, to keep the rules inside the message
		 */
		css.applyNamespace = namespace => css.forEach(obj => {
			if (obj.type === 'media') {
				obj.subStyles.applyNamespace(namespace);
			} else {
				obj.selector = cssSelectors(obj.selector).map(selector =>
					(namespace + ' .mail-body ' + selector.replace(/\./g, '.msg-'))
					.replace(/\sbody/gi, '')
				).join(',');
			}
		});
		return css;
	},

	cssWalk = (rules, css) => {
		for (const rule of rules) {
			if (rule instanceof CSSMediaRule) {
				css.push({
					selector: '@media ' + rule.media.mediaText,
					type: 'media',
					subStyles: cssWalk(rule.cssRules, cssList())
				});
			} else if (rule instanceof CSSStyleRule) {
				// Nested rules are left out, and the other @ rules (@import,
				// @font-face, @keyframes, ...) above
				const style = rule.style;
				// A shorthand now, which the browser lists as its longhands
				style.removeProperty('white-space');
				for (let i = style.length; i--;) {
					const property = style[i];
					const value = style.getPropertyValue(property);
					if ('-' === property[0] || cssPending(value) || cssLoads(value)) {
						style.removeProperty(property);
					}
				}
				const selector = rule.selectorText
					// Remove :root and html
					.split(/\s+/g).map(item => item.replace(/^(:root|html)$/, '')).join(' ').trim();
				selector && style.length && css.push({
					selector: selector,
					rules: style.cssText
				});
			}
		}
		return css;
	},

	/**
	 * The rules of a <style> block, as the browser parses them: a parser of our
	 * own read some blocks differently than the browser does, which let rules
	 * out of the message and declarations past the filter. Without constructable
	 * style sheets there are none, and the message shows without its <style>
	 * blocks, as with "allow styles" off.
	 *
	 * @param source css string to be parsed
	 *
	 * @return array of rules
	 */
	parseCSS = source => {
		const css = cssList();
		if (source && cssParses) {
			const sheet = new CSSStyleSheet();
			try {
				// Ignores @import
				sheet.replaceSync(source);
			} catch {
				return css;
			}
			cssWalk(sheet.cssRules, css);
		}
		return css;
	},

	/**
	 * The images a <style> block sizes or fades into a tracking pixel, read
	 * whether styles are allowed or not. Rules in @media blocks are left out:
	 * they size images for one screen or another on purpose.
	 */
	cssPixelImages = root => {
		const images = new Set(), style = createElement('i').style;
		root.querySelectorAll('style').forEach(block =>
			parseCSS(block.textContent).forEach(rule => {
				style.cssText = rule.rules || '';
				if ((style.width && 2 > cssPixels(style.width))
				 || (style.height && 2 > cssPixels(style.height))
				 || (style.maxWidth && 3 > cssPixels(style.maxWidth))
				 || (style.maxHeight && 3 > cssPixels(style.maxHeight))
				 || (style.opacity && 0.01 > parseFloat(style.opacity))
				) try {
					root.querySelectorAll(rule.selector).forEach(el => 'IMG' === el.tagName && images.add(el));
				} catch {
					// A selector this browser does not know
				}
			})
		);
		return images;
	};

export const

	/**
	 * @param {string} text
	 * @returns {string}
	 */
	encodeHtml = text => (text?.toString?.() || '' + text).replace(htmlre, m => htmlmap[m]),

	/**
	 * Clears the Message Html for viewing
	 * @param {string} text
	 * @returns {string}
	 */
	cleanHtml = (html, oAttachments, msgId) => {
		let aColor;
		const
			debug = false, // Config()->Get('debug', 'enable', false);
			detectHiddenImages = true, // !!SettingsGet('try_to_detect_hidden_images'),

			bqLevel = parseInt(SettingsUserStore.maxBlockquotesLevel()),

			result = {
				hasExternals: false,
				tracking: false,
				trackingPixels: 0,
				linkedData: []
			},

			isMsg = !!msgId,

			findAttachmentByCid = cId => oAttachments.findByCid(cId),
			findLocationByCid = cId => {
				const attachment = findAttachmentByCid(cId);
				return attachment?.contentLocation ? attachment : 0;
			},

			// convert body attributes to CSS
			tasks = {
				link: value => aColor = value,
				text: (value, node) => node.style.color = value,
				topmargin: (value, node) => node.style.marginTop = pInt(value) + 'px',
				leftmargin: (value, node) => node.style.marginLeft = pInt(value) + 'px',
				bottommargin: (value, node) => node.style.marginBottom = pInt(value) + 'px',
				rightmargin: (value, node) => node.style.marginRight = pInt(value) + 'px'
			},
			allowedAttributes = [
				// Tachyon
//				'data-x-href-broken',
//				'data-x-href-tracking',
				'data-x-src',
//				'data-x-src-hidden',
//				'data-x-src-tracking',
//				'data-x-src-broken',
//				'data-x-style-url',
//				'data-x-style-broken-urls',
				// defaults
				'name',
				'dir', 'lang', 'style', 'title',
				'background', 'bgcolor', 'alt', 'height', 'width', 'src', 'href',
				'border', 'bordercolor', 'charset', 'direction',
				// a
				'download', 'hreflang',
				// body
				'alink', 'bottommargin', 'leftmargin', 'link', 'rightmargin', 'text', 'topmargin', 'vlink',
				// col
				'align', 'valign',
				// font
				'color', 'face', 'size',
				// hr
				'noshade',
				// img
				// srcset and sizes are not allowed: only src goes through the
				// remote content consent and proxy rewrite below, so a srcset
				// URL loaded without asking (directly, or relative to this
				// origin through ?/ProxyExternal as a read receipt).
				'hspace', 'vspace',
				// meter
				'low', 'high', 'optimum', 'value',
				// ol
				'reversed', 'start',
				// table
				'cols', 'rows', 'frame', 'rules', 'summary', 'cellpadding', 'cellspacing',
				// th
				'abbr', 'scope',
				// td
				'colspan', 'rowspan', 'headers'
				// others
				//'class', 'id', 'target'
			];

		if (SettingsUserStore.allowStyles() && cssParses) {
			allowedAttributes.push('class');
		} else {
			msgId = 0;
		}

		tmpl.innerHTML = html
//			.replace(/<pre[^>]*>[\s\S]*?<\/pre>/gi, pre => pre.replace(/\n/g, '\n<br>'))
			// Not supported by <template> element
//			.replace(/<!doctype[^>]*>/gi, '')
//			.replace(/<\?xml[^>]*\?>/gi, '')
			// https://github.com/the-djmaze/snappymail/issues/1860
			.replace(/<(\/?)x-html(\s[^>]*)?>/gi, '')
			.replace(/<(\/?)head(\s[^>]*)?>/gi, '')
			.replace(/<(\/?)body(\s[^>]*)?>/gi, '<$1div class="mail-body"$2>')
//			.replace(/<\/?(html|head)[^>]*>/gi, '')
			// Fix Reddit https://github.com/the-djmaze/snappymail/issues/540
			.replace(/<span class="preview-text"[\s\S]+?<\/span>/, '')
			// https://github.com/the-djmaze/snappymail/issues/900
			.replace(/\u2028/g,' ')
			// https://github.com/the-djmaze/snappymail/issues/1415
			.replace(/<br>\s*<\/p>/gi,'</p>')
			.trim();
		html = '';

		// Strip all comments
		const nodeIterator = document.createNodeIterator(tmpl.content, NodeFilter.SHOW_COMMENT);
		while (nodeIterator.nextNode()) {
			nodeIterator.referenceNode.remove();
		}

		/**
		 * Basic support for Linked Data (Structured Email)
		 * https://json-ld.org/
		 * https://structured.email/
		 **/
		tmpl.content.querySelectorAll('script[type="application/ld+json"]').forEach(oElement => {
			// Could be array of objects or single object
			try {
				const data = JSON.parse(oElement.textContent);
				(isArray(data) ? data : [data]).forEach(entry => result.linkedData.push(entry));
			} catch (e) {
				console.error(e, oElement.textContent);
			}
		});

		// https://github.com/the-djmaze/snappymail/issues/1125
		tmpl.content.querySelectorAll(keepTagContent).forEach(oElement => replaceWithChildren(oElement));

		// An element the parser does not know, like <root> or <my-tag>, is inert,
		// so drop only the tag: removing it took everything inside it along (#191).
		// <xml> is Outlook's settings block, whose content is noise.
		tmpl.content.querySelectorAll('*').forEach(oElement =>
			oElement instanceof HTMLElement
			&& (oElement instanceof HTMLUnknownElement || oElement.tagName.includes('-'))
			&& 'XML' !== oElement.tagName
			&& replaceWithChildren(oElement)
		);

		// Before the classes the rules match on are renamed or dropped
		const cssPixelImgs = cssPixelImages(tmpl.content);

		tmpl.content.querySelectorAll(
			':not('+allowedTags+'),a:empty,span:empty'
			+ (0 < bqLevel ? ',' + (new Array(1 + bqLevel).fill('blockquote').join(' ')) : '')
		).forEach(oElement => oElement.remove());
/*		// Is this slower or faster?
		).forEach(oElement => {
			if (!node || !node.contains(oElement)) {
				oElement.remove();
				node = oElement;
			}
		});
*/

		/**
		 * A <body> inside a blockquote belongs to the quoted message's own
		 * document, not to this one. Left marked, it is the first .mail-body in
		 * document order whenever the message itself is a fragment, which a reply
		 * usually is, so bodyAsHTML() quotes the quote and drops what the sender
		 * wrote. Marking only the first <body> instead, as upstream does, stops
		 * the sibling merge below from matching anything.
		 * https://github.com/the-djmaze/snappymail/issues/2089
		 */
		tmpl.content.querySelectorAll('blockquote .mail-body').forEach(oElement =>
			oElement.classList.remove('mail-body')
		);

		// https://github.com/the-djmaze/snappymail/issues/1641
		let body = tmpl.content.querySelector('.mail-body');
		[...tmpl.content.querySelectorAll('.mail-body + .mail-body')]
			.forEach(oElement => body.append(...oElement.childNodes));
/*
			.forEach(oElement => {
				let bq = createElement('blockquote');
				bq.append(...oElement.childNodes);
				body.replaceWith(bq);
			});
*/

		[...tmpl.content.querySelectorAll('*')].forEach(oElement => {
			const name = oElement.tagName,
				oStyle = oElement.style;

			if ('STYLE' === name) {
				let css = msgId ? parseCSS(oElement.textContent) : [];
				if (css.length) {
					css.applyNamespace(msgId);
					css = css.toString();
					if (SettingsUserStore.removeColors()) {
						css = css.replace(/(background-)?color:[^};]+;?/g, '');
					}
					oElement.textContent = css;
				} else {
					oElement.remove();
				}
				return;
			}

			if ('XMP' === name) {
				const pre = createElement('pre');
				pre.innerHTML = encodeHtml(oElement.innerHTML);
				oElement.replaceWith(pre);
				return;
			}

			// \MailSo\Base\HtmlUtils::ClearTags()
			if ('none' == oStyle.display
			 || 'hidden' == oStyle.visibility
//			 || (oStyle.lineHeight && 1 > parseFloat(oStyle.lineHeight)
//			 || (oStyle.maxHeight && 1 > parseFloat(oStyle.maxHeight)
//			 || (oStyle.maxWidth && 1 > parseFloat(oStyle.maxWidth)
//			 || ('0' === oStyle.opacity
			) {
				// A hidden remote image can only be there to count the open
				'IMG' === name && httpre.test(oElement.getAttribute('src') || '') && ++result.trackingPixels;
				oElement.remove();
				return;
			}

			const aAttrsForRemove = [],
				className = oElement.className,
				hasAttribute = name => oElement.hasAttribute(name),
				getAttribute = name => hasAttribute(name) ? oElement.getAttribute(name).trim() : '',
				setAttribute = (name, value) => oElement.setAttribute(name, value),
				delAttribute = name => {
					let value = getAttribute(name);
					oElement.removeAttribute(name);
					return value;
				};

			if ('mail-body' === className) {
				forEachObjectEntry(tasks, (name, cb) =>
					hasAttribute(name) && cb(delAttribute(name), oElement)
				);
			} else if (msgId && className) {
				oElement.className = className.replace(/(^|\s+)/g, '$1msg-');
			}

			if (oElement.hasAttributes()) {
				let i = oElement.attributes.length;
				while (i--) {
					let sAttrName = oElement.attributes[i].name.toLowerCase();
					if (!allowedAttributes.includes(sAttrName) && ('class' !== sAttrName || 'mail-body' !== className)) {
						delAttribute(sAttrName);
						aAttrsForRemove.push(sAttrName);
					}
				}
			}

			let value;

			// A name makes the element a named property of document (img, form,
			// embed, object) or window (a), and those hide the app's own, such
			// as document.createElement, while the message is shown. Prefixed
			// like the classes, it can't hit anything the app uses.
			value = getAttribute('name');
			value && !value.startsWith('msg-') && setAttribute('name', 'msg-' + value);

//			if ('TABLE' === name || 'TD' === name || 'TH' === name) {
			if (!oStyle.backgroundImage) {
				if ('TD' !== name && 'TH' !== name) {
					['width','height'].forEach(key => {
						if (hasAttribute(key)) {
							value = delAttribute(key);
							oStyle[key] || (oStyle[key] = value.includes('%') ? value : value + 'px');
						}
					});
					// Make width responsive
					value = oStyle.width;
					if (100 < parseInt(value,10) && !oStyle.maxWidth) {
						oStyle.maxWidth = value;
						oStyle.width = '100%';
					}
					// Make height responsive
					value = oStyle.removeProperty('height');
					if (value && !oStyle.maxHeight) {
						oStyle.maxHeight = value;
					}
				}
			}
//			} else
			if ('A' === name) {
				value = oElement.href;
				if (!/^([a-z]+):/i.test(value)) {
					setAttribute('data-x-href-broken', value);
					delAttribute('href');
				} else if (!schemesre.test(value)) {
					setAttribute('data-x-href-disallowed', value);
					delAttribute('href');
				} else {
					oElement.href = stripTracking(value);
					if (oElement.href != value) {
						result.tracking = true;
						setAttribute('data-x-href-tracking', value);
					}
					setAttribute('target', '_blank');
//					setAttribute('rel', 'external nofollow noopener noreferrer');
				}
				setAttribute('tabindex', '-1');
				aColor && !oElement.style.color && (oElement.style.color = aColor);
			}

//			if (['CENTER','FORM'].includes(name)) {
			if (nonEmptyTags.includes(name) && ('' == oElement.textContent.trim())) {
				('A' !== name || !oElement.querySelector('IMG')) && replaceWithChildren(oElement);
				return;
			}

			// SVG xlink:href
			/*
			if (hasAttribute('xlink:href')) {
				delAttribute('xlink:href');
			}
			*/

			let skipStyle = false;
			if (isMsg) {
				value = isMsg && delAttribute('src');
				if (value) {
					if ('IMG' === name) {
						oElement.loading = 'lazy';
						let attachment;
						if (value.startsWith('cid:'))
						{
							setAttribute('data-x-src', value);
							value = value.slice(4);
							attachment = findAttachmentByCid(value);
							if (attachment?.download) {
								oElement.src = attachment.linkPreview();
//								oElement.title || (oElement.title = '+attachment.fileName);
								attachment.isInline(true);
								attachment.isLinked(true);
							}
						}
						else if ((attachment = findLocationByCid(value)))
						{
							if (attachment.download) {
								oElement.src = attachment.linkPreview();
								attachment.isLinked(true);
							}
						}
						else if (detectHiddenImages
							&& ((oStyle.maxHeight && 3 > cssPixels(oStyle.maxHeight))
								|| (oStyle.maxWidth && 3 > cssPixels(oStyle.maxWidth))
								|| (oStyle.width && 2 > cssPixels(oStyle.width))
								|| openTrackers.some(re => re.test(value))
								|| cssPixelImgs.has(oElement)
								// Invisible, yet a browser still loads it
								|| (oStyle.opacity && 0.01 > parseFloat(oStyle.opacity))
						)) {
							skipStyle = true;
							oStyle.display = 'none';
	//						setAttribute('style', 'display:none');
							setAttribute('data-x-src-hidden', value);
							++result.trackingPixels;
						}
						else if (httpre.test(value))
						{
							let src = stripTracking(value);
							if (src != value) {
								result.tracking = true;
								setAttribute('data-x-src-tracking', value);
							}
							setAttribute('data-x-src', src);
							result.hasExternals = true;
							oElement.alt || (oElement.alt = src.replace(/^.+\/([^/?]+).*$/, '$1').slice(-20));
						}
						else if (value.startsWith('data:image/'))
						{
							oElement.src = value;
						}
						else
						{
							setAttribute('data-x-src-broken', value);
						}
					}
					else
					{
						setAttribute('data-x-src-broken', value);
					}
				}
			}

			if (hasAttribute('background')) {
				oStyle.backgroundImage = 'url("' + delAttribute('background') + '")';
			}

			if (hasAttribute('bgcolor')) {
				oStyle.backgroundColor = delAttribute('bgcolor');
			}

			if (hasAttribute('color')) {
				oStyle.color = delAttribute('color');
			}

			// Only the three properties below go through the remote content and
			// cid: handling, and not on a hidden tracking pixel. A url() in any
			// other property (border-image-source, mask-image, filter, ...) would
			// load without consent, a relative one through ?/ProxyExternal on this
			// origin, so drop those outright.
			for (let i = oStyle.length; i--;) {
				const property = oStyle[i], value = oStyle.getPropertyValue(property);
				if (cssPending(value) || ((skipStyle || !['background-image', 'list-style-image', 'content'].includes(property))
				 && /\b(?:url|image|cross-fade|element|src)\s*\(/i.test(value))) {
					oStyle.removeProperty(property);
				}
			}

			if (!skipStyle) {
/*
				if ('fixed' === oStyle.position) {
					oStyle.position = 'absolute';
				}
*/
				oStyle.removeProperty('behavior');
				oStyle.removeProperty('cursor');
				oStyle.removeProperty('min-width');

				const
					urls_remote = [], // 'data-x-style-url'
					urls_broken = []; // 'data-x-broken-style-src'
				['backgroundImage', 'listStyleImage', 'content'].forEach(property => {
					const value = oStyle[property];
					// Every url(): one with an inline image first let the remote
					// layers or image-set() candidates after it load without consent
					if (value && /url\s*\(/i.test(value)) {
						oStyle[property] = null;
						if (!cssLoads(value)) {
							oStyle[property] = value;
						} else for (const m of value.matchAll(/url\s*\(([^)]+)\)/gi)) {
							const found = m[1].replace(/^["'\s]+|["'\s]+$/g, ''),
								lowerUrl = found.toLowerCase();
							if (lowerUrl.startsWith('cid:')) {
								const attachment = findAttachmentByCid(found);
								if (attachment?.linkPreview && name) {
									oStyle[property] = "url('" + attachment.linkPreview() + "')";
									attachment.isInline(true);
									attachment.isLinked(true);
								}
							} else if (httpre.test(lowerUrl)) {
								result.hasExternals = true;
								urls_remote.push([property, found]);
							} else if (!lowerUrl.startsWith('data:image/')) {
								urls_broken.push([property, found]);
							}
						}
					}
				});
//				oStyle.removeProperty('background-image');
//				oStyle.removeProperty('list-style-image');

				if (urls_remote.length) {
					setAttribute('data-x-style-url', JSON.stringify(urls_remote));
				}
				if (urls_broken.length) {
					setAttribute('data-x-style-broken-urls', JSON.stringify(urls_broken));
				}
/*
				// https://github.com/the-djmaze/snappymail/issues/1082
				if (11 > pInt(oStyle.fontSize)) {
					oStyle.removeProperty('font-size');
				}
*/
				// Removes background and color
				// Many e-mails incorrectly only define one, not both
				// And in dark theme mode this kills the readability
				if (SettingsUserStore.removeColors()) {
					oStyle.removeProperty('background-color');
					oStyle.removeProperty('background-image');
					oStyle.removeProperty('color');
				}

				oStyle.cssText && (oStyle.cssText = cleanCSS(oStyle.cssText));
			}

			if (debug && aAttrsForRemove.length) {
				setAttribute('data-removed-attrs', aAttrsForRemove.join(', '));
			}
		});

		/**
		 * A table with no width of its own shrink wraps to its content. The widths
		 * above are percentages by now, which resolve against that shrink wrapped
		 * width rather than against the pane, so a fixed width mail inside the bare
		 * wrapper table most senders use collapsed into a column one word across.
		 * Only a wrapper that holds one of those percentages is given a width, so
		 * an ordinary small table in the body of a message still sizes to its own
		 * content. Those come with a max-width; a bare width:100% is the sender's
		 * own, like an image filling a fixed width cell, and stretched that cell
		 * to the pane.
		 */
		tmpl.content.querySelectorAll('table').forEach(table => {
			if (!table.style.width
			 && [...table.querySelectorAll('table,img')].some(el => el.style.width.includes('%') && el.style.maxWidth)) {
				table.style.width = '100%';
			}
		});

		isMsg && blockquoteSwitcher();

//		return tmpl.content.firstChild;
		result.html = tmpl.innerHTML.trim();
		return result;
	},

	/**
	 * @param {string} html
	 * @returns {string}
	 */
	htmlToPlain = html => {
		if (SettingsUserStore.markdown()) {
			return htmlToMarkdown(html);
		}
		const
			hr = '⎯'.repeat(64),
			forEach = (selector, fn) => tmpl.content.querySelectorAll(selector).forEach(fn),
			blockquotes = node => {
				let bq;
				while ((bq = node.querySelector('blockquote'))) {
					// Convert child blockquote first
					blockquotes(bq);
					// Convert blockquote
//					bq.innerHTML = '\n' + ('\n' + bq.innerHTML.replace(/\n{3,}/gm, '\n\n').trim() + '\n').replace(/^/gm, '&gt; ');
//					replaceWithChildren(bq);
					bq.replaceWith(
						'\n' + ('\n' + bq.textContent.replace(/\n{3,}/g, '\n\n').trim() + '\n').replace(/^/gm, '> ')
					);
				}
			};

		html = html
			.replace(/<pre[^>]*>([\s\S]*?)<\/pre>/gim, (...args) =>
				1 < args.length ? args[1].toString().replace(/\n/g, '<br>') : '')
			// Remove line duplication
			.replace(/<br><\/div>/gi, '</div>')
			.replace(/\r?\n/g, '')
			.replace(/\s+/gm, ' ');

		while (/<(div|tr)[\s>]/i.test(html)) {
			html = html.replace(/\n*<(div|tr)(\s[\s\S]*?)?>\n*/gi, '\n');
		}
		while (/<\/(div|tr)[\s>]/i.test(html)) {
			html = html.replace(/\n*<\/(div|tr)(\s[\s\S]*?)?>\n*/gi, '\n');
		}

		tmpl.innerHTML = html
			.replace(/<t[dh](\s[\s\S]*?)?>/gi, '\t')
			.replace(/<\/tr(\s[\s\S]*?)?>/gi, '\n');

		forEach('style', node => node.remove());

		// lines
		forEach('hr', node => node.replaceWith(`\n\n${hr}\n\n`));

		// headings
		forEach('h1,h2,h3,h4,h5,h6', h => h.replaceWith(`\n\n${'#'.repeat(h.tagName[1])} ${h.textContent}\n\n`));

		// paragraphs
		forEach('p', node => {
			node.prepend('\n\n');
			if ('' == node.textContent.trim()) {
				node.remove();
			} else {
				node.after('\n\n');
			}
		});

		// proper indenting and numbering of (un)ordered lists
		forEach('ol,ul', node => {
			let prefix = '',
				parent = node,
				ordered = 'OL' == node.tagName,
				i = 0;
			while ((parent = parent?.parentNode?.closest?.('ol,ul'))) {
				prefix = '    ' + prefix;
			}
			node.querySelectorAll(':scope > li').forEach(li => {
				li.prepend('\n' + prefix + (ordered ? `${++i}. ` : ' * '));
			});
			node.prepend('\n\n');
			node.after('\n\n');
		});

		// Convert anchors
		forEach('a', a => {
			let txt = a.textContent, href = a.href;
			return a.replaceWith(
				txt.replace(/[\s()-]+/g, '').includes(href.replace(/^[a-z]:/, '').replace(/[\s()-]+/g, ''))
				? txt
				: txt + ' ' + href + ' '
			);
		});

		// Bold
		forEach('b,strong', b => b.replaceWith(`**${b.textContent}**`));
		// Italic
		forEach('i,em', i => i.replaceWith(`*${i.textContent}*`));

		// Convert line-breaks
		tmpl.innerHTML = tmpl.innerHTML
			.replace(/\n{3,}/gm, '\n\n')
			.replace(/\n<br[^>]*>/g, '\n')
			.replace(/<br[^>]*>\n/g, '\n');
		forEach('br', br => br.replaceWith('\n'));

		// Blockquotes must be last
		blockquotes(tmpl.content);

		return (tmpl.content.textContent || '').trim();
	},

	htmlToMarkdown = html => {
		tmpl.innerHTML = html;
		return turndown.turndown(tmpl.content);
	},

	/**
	 * @param {string} plain
	 * @param {boolean} findEmailAndLinksInText = false
	 * @returns {string}
	 */
	plainToHtml = plain => {
		plain = plain.toString()
			.replace(/\r/g, '')
			.replace(/^>[> ]>+/gm, ([match]) => (match ? match.replace(/[ ]+/g, '') : match))
			// https://github.com/the-djmaze/snappymail/issues/900
			.replace(/\u2028/g,' ');

		let bIn = false,
			bDo = true,
			bStart = true,
			aNextText = [],
			aText = plain.split('\n');

		do {
			bDo = false;
			aNextText = [];
			aText.forEach(sLine => {
				bStart = '>' === sLine.slice(0, 1);
				if (bStart && !bIn) {
					bDo = true;
					bIn = true;
					aNextText.push('~~~blockquote~~~');
					aNextText.push(sLine.slice(1));
				} else if (!bStart && bIn) {
					if (sLine) {
						bIn = false;
						aNextText.push('~~~/blockquote~~~');
						aNextText.push(sLine);
					} else {
						aNextText.push(sLine);
					}
				} else if (bStart && bIn) {
					aNextText.push(sLine.slice(1));
				} else {
					aNextText.push(sLine);
				}
			});

			if (bIn) {
				bIn = false;
				aNextText.push('~~~/blockquote~~~');
			}

			aText = aNextText;
		} while (bDo);

		tmpl.innerHTML = aText.join('\n')
			// .replace(/~~~\/blockquote~~~\n~~~blockquote~~~/g, '\n')
			// The quote too: a URL or address in the text goes into href="",
			// and one with a quote in it would close that and add attributes
			.replace(/[&<>"]/g, m => htmlmap[m])
			.replace(urlRegExp, (...m) => {
				let url = m[0].replace(/&(amp|lt|gt|quot);/g, (e, n) => ({ amp: '&', lt: '<', gt: '>', quot: '"' })[n]),
					tail = '';
				// Strip trailing unmatched closing brackets (e.g. URL wrapped in parentheses)
				for (const [open, close] of [['(', ')'], ['[', ']'], ['<', '>']]) {
					while (url.endsWith(close) && (url.split(open).length - 1) < (url.split(close).length - 1)) {
						url = url.slice(0, -1);
						tail = close + tail;
					}
				}
				// stripTracking() may decode the real target out of the URL, and
				// that can hold anything, so it is encoded, and only http(s) links
				const clean = stripTracking(url);
				url = encodeHtml(/^https?:\/\//i.test(clean) ? clean : url);
				return `<a href="${url}" target="_blank">${url}</a>` + encodeHtml(tail);
			})
			.replace(email, '$1<a href="mailto:$2">$2</a>')
			.replace(tel, '<a href="$1">$1</a>')
			.replace(/~~~blockquote~~~\s*/g, '<blockquote>')
			.replace(/\s*~~~\/blockquote~~~/g, '</blockquote>')
			.replace(/\n/g, '<br>');
		blockquoteSwitcher();
		return tmpl.innerHTML.trim();
	};

rl.Utils = {
	cleanHtml: cleanHtml,
	htmlToPlain: htmlToPlain,
	plainToHtml: plainToHtml,
	htmlToMarkdown: htmlToMarkdown
//	markdownToHtml: md => marked.parse(md)
};
