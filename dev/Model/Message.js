import ko from 'ko';

import { i18n } from 'Common/Translator';

import { doc, elementById, SettingsGet } from 'Common/Globals';
import { encodeHtml, plainToHtml, htmlToPlain, cleanHtml } from 'Common/Html';
import { forEachObjectEntry, b64EncodeJSONSafe } from 'Common/Utils';
import { serverRequestRaw, proxy } from 'Common/Links';
import { addObservablesTo, addComputablesTo } from 'External/ko';

import { FolderUserStore } from 'Stores/User/Folder';
import { SettingsUserStore } from 'Stores/User/Settings';

import { FileInfo, RFC822 } from 'Common/File';
import { AttachmentCollectionModel } from 'Model/AttachmentCollection';
import { EmailCollectionModel } from 'Model/EmailCollection';
import { MimeHeaderCollectionModel } from 'Model/MimeHeaderCollection';
//import { MimeHeaderAutocryptModel } from 'Model/MimeHeaderAutocrypt';
import { AbstractModel } from 'Knoin/AbstractModel';

import { LanguageStore } from 'Stores/Language';

import Remote from 'Remote/User/Fetch';

import { MimeToMessage } from 'Mime/Utils';

import { PgpUserStore, armoredMessage } from 'Stores/User/Pgp';
import { IdentityUserStore } from 'Stores/User/Identity';
import { Passphrases } from 'Storage/Passphrases';

const
	// OpenPGP.js hands over one character per byte, GnuPG a decoded string.
	// Only the first is valid UTF-8 once taken as bytes, unless both are ASCII.
	utf8Text = data => {
		try {
			return [...data].some(c => c.charCodeAt(0) > 0xFF) ? data
				: new TextDecoder('utf-8', {fatal: true}).decode(Uint8Array.from(data, c => c.charCodeAt(0)));
		} catch {
			return data;
		}
	},

	inDomain = (domain, base) => !!base && (domain === base || domain.endsWith('.' + base)),

	/**
	 * Whether an SPF or DMARC result passed for the sender's domain. DMARC
	 * names the From domain itself, SPF the envelope sender's, which may be a
	 * subdomain of it or the other way round.
	 */
	authPassed = (results, domain, exact) => results.some(([status, id]) => {
		id = (id || '').toLowerCase().replace(/^.*@/, '');
		return 'pass' === status && (domain === id || (!exact && (inDomain(domain, id) || inDomain(id, domain))));
	}),

	/**
	 * Whether a remote images whitelist entry covers a sender address or else an
	 * image URL. "user@example.com" is that address, "@example.com" and
	 * "example.com" that domain and its subdomains, "://cdn.example.com" (or
	 * with http or https in front) that host; a path after the host narrows it
	 * to the URLs under it. They were
	 * matched anywhere in the address or URL, so "://cdn.example.com" also took
	 * https://cdn.example.com.evil.example/ and "example.com" took
	 * bob@example.com.evil.example.
	 */
	whitelistCovers = (entry, email, src) => {
		entry = entry.toLowerCase();
		if (email) {
			email = email.toLowerCase();
			const domain = email.slice(email.lastIndexOf('@') + 1);
			return entry.includes('@')
				? (entry.startsWith('@') ? inDomain(domain, entry.slice(1)) : email === entry)
				: !/[:/]/.test(entry) && inDomain(domain, entry);
		}
		let url;
		try {
			url = new URL(src, location.href);
		} catch {
			return false;
		}
		const scheme = entry.match(/^(?:https?)?:\/\//),
			exact = !!scheme,
			hostPath = exact ? entry.slice(scheme[0].length) : entry,
			slash = hostPath.includes('/') ? hostPath.indexOf('/') : hostPath.length,
			host = hostPath.slice(0, slash);
		return !entry.includes('@')
			&& (exact ? url.host === host : inDomain(url.hostname, host))
			&& url.pathname.toLowerCase().startsWith(hostPath.slice(slash));
	},

	PreviewHTML = `<html>
<head>
	<meta charset="utf-8">
	<title></title>
	<style>
html, body {
	margin: 0;
	padding: 0;
}

header {
	background: rgba(125,128,128,0.3);
	border-bottom: 1px solid #888;
}

header h1 {
	font-size: 120%;
}

header * {
	margin: 5px 0;
}

header time {
	float: right;
}

blockquote {
	border-left: 2px solid rgba(125,128,128,0.5);
	margin: 0;
	padding: 0 0 0 10px;
}

pre {
	white-space: pre-wrap;
	word-wrap: break-word;
	word-break: normal;
}

body > * {
	padding: 0.5em 1em;
}

#attachments > * {
	border: 1px solid rgba(125,128,128,0.5);
	padding: 0.25em;
	margin-right: 1em;
}
#attachments > *::before {
	content: '📎 ';
}
	</style>
</head>
<body></body>
</html>`,

	msgHtml = msg => cleanHtml(msg.html(), msg.attachments(), '#rl-msg-' + msg.hash),

	toggleTag = (message, keyword) => {
		const lower = keyword.toLowerCase(),
			flags = message.flags,
			isSet = flags.includes(lower);
		Remote.request('MessageSetKeyword', iError => {
			if (!iError) {
				isSet ? flags.remove(lower) : flags.push(lower);
			}
		}, {
			folder: message.folder,
			uids: message.uid,
			keyword: keyword,
			setAction: isSet ? 0 : 1
		})
	},

	/**
	 * @param {EmailCollectionModel} emails
	 * @param {Object} unic
	 * @param {Map} localEmails
	 */
	replyHelper = (emails, unic, localEmails) =>
		emails.forEach(email =>
			unic[email.email] || localEmails.has(email.email) || localEmails.set(email.email, email)
		);

export class MessageModel extends AbstractModel {
	constructor() {
		super();

		Object.assign(this, {
			folder: '',
			uid: 0,
			hash: '',
			from: new EmailCollectionModel,
			to: new EmailCollectionModel,
			cc: new EmailCollectionModel,
			bcc: new EmailCollectionModel,
			sender: new EmailCollectionModel,
			replyTo: new EmailCollectionModel,
			deliveredTo: new EmailCollectionModel,
			body: null,
			draftInfo: [],
			dkim: [],
			spf: [],
			dmarc: [],
			messageId: '',
			inReplyTo: '',
			references: '',
//			autocrypt: ko.observableArray(),
			hasVirus: null, // or boolean when scanned
			priority: 3, // Normal
			senderEmailsString: '',
			senderClearEmailsString: '',
			isSpam: false,
			spamScore: 0,
			spamResult: '',
			size: 0,
			readReceipt: '',
			preview: null,

			attachments: ko.observableArray(new AttachmentCollectionModel),
			threads: ko.observableArray(),
			threadUnseen: ko.observableArray(),
			unsubsribeLinks: ko.observableArray(),
			flags: ko.observableArray(),
			headers: ko.observableArray(new MimeHeaderCollectionModel)
		});

		addObservablesTo(this, {
			subject: '',
			plain: '',
			html: '',
			dateTimestamp: 0,
			dateTimestampSource: 0,

			// Also used by Selector
			focused: false,
			selected: false,
			checked: false,

			isHtml: false,
			hasImages: false,
			hasExternals: false,
			hasTracking: false,
			trackingPixels: 0,

			encrypted: false,

			pgpSigned: null,
			pgpEncrypted: null,
			pgpDecrypted: false,

			smimeSigned: null,
			smimeEncrypted: null,
			smimeDecrypted: false,

			// rfc8621
			id: '',
//			threadId: ''

			/**
			 * Basic support for Linked Data (Structured Email)
			 * https://json-ld.org/
			 * https://structured.email/
			 **/
			linkedData: []
		});

		addComputablesTo(this, {
			attachmentIconClass: () =>
				this.encrypted() ? 'icon-lock' : FileInfo.getAttachmentsIconClass(this.attachments()),
			threadsLen: () => rl.app.messageList.threadUid() ? 0 : this.threads().length,
			threadUnseenLen: () => rl.app.messageList.threadUid() ? 0 : this.threadUnseen().length,

			threadsLenText: () => {
				const unseenLen = this.threadUnseenLen();
				return this.threadsLen() + (unseenLen > 0 ? '/' + unseenLen : '');
			},

			isUnseen: () => !this.flags().includes('\\seen'),
			isFlagged: () => this.flags().includes('\\flagged'),
			isDeleted: () => this.flags().includes('\\deleted'),
//			isJunk: () => this.flags().includes('$junk') && !this.flags().includes('$nonjunk'),
//			isPhishing: () => this.flags().includes('$phishing'),

			tagOptions: () => {
				const tagOptions = [];
				FolderUserStore.currentFolder().optionalTags().forEach(value => {
					let lower = value.toLowerCase();
					tagOptions.push({
						css: 'msgflag-' + lower,
						value: value,
						checked: this.flags().includes(lower),
						label: i18n('MESSAGE_TAGS/'+lower, 0, value),
						toggle: (/*obj*/) => toggleTag(this, value)
					});
				});
				return tagOptions
			},

			whitelistOptions: () => {
				let options = [];
				if ('match' === SettingsUserStore.viewImages()) {
					let from = this.from[0],
						list = SettingsUserStore.viewImagesWhitelist(),
						counts = {};
					this.html().match(/src=["'][^"']+/g)?.forEach(m => {
						m = m.replace(/^.+(:\/\/[^/]+).+$/, '$1');
						if (counts[m]) {
							++counts[m];
						} else {
							counts[m] = 1;
							options.push(m);
						}
					});
					options = options.filter(txt => !list.includes(txt)).sort((a,b) => (counts[a] < counts[b])
						? 1
						: (counts[a] > counts[b] ? -1 : a.localeCompare(b))
					);
					from && !list.includes(from.email) && options.unshift(from.email);
				}
				return options;
			}
		});

		this.smimeSigned.subscribe(value =>
			value?.body && MimeToMessage(value.body, this)
		);
	}

	get requestHash() {
		return b64EncodeJSONSafe({
			folder: this.folder,
			uid: this.uid,
			mimeType: RFC822,
			fileName: (this.subject() || 'message') + '-' + this.hash + '.eml',
			accountHash: SettingsGet('accountHash')
		});
	}

	toggleTag(keyword) {
		toggleTag(this, keyword);
	}

	/**
	 * SPF, DKIM and DMARC as the list shows them, or nothing when the server
	 * added no Authentication-Results, so a row is not filled with "none" icons
	 * @returns {Array}
	 */
	authResults() {
		// The order of the message view (#245)
		const results = [['DKIM', this.dkim], ['DMARC', this.dmarc], ['SPF', this.spf]];
		return results.some(([, data]) => data.length)
			? results.map(([name, data]) => {
				const status = data[0]?.[0] || 'none';
				return {
					css: 'none' === status ? 'icon-ban'
						: ('pass' === status ? 'icon-check iconcolor-green' : 'icon-x iconcolor-red'),
					title: name + ': ' + status
				};
			})
			: [];
	}

	/**
	 * The meter's bands in the message view: below 33 low, from 66 high
	 * @returns {string}
	 */
	spamLevel() {
		return this.spamResult
			? (this.isSpam || 66 <= this.spamScore ? 'high' : (33 <= this.spamScore ? 'medium' : 'low'))
			: '';
	}

	spamStatus() {
		let spam = this.spamResult;
		return spam ? i18n(this.isSpam ? 'GLOBAL/SPAM' : 'GLOBAL/NOT_SPAM') + ': ' + spam : '';
	}

	/**
	 * @returns {string}
	 */
	friendlySize() {
		return FileInfo.friendlySize(this.size);
	}

	computeSenderEmail() {
		const list = this[
			[FolderUserStore.sentFolder(), FolderUserStore.draftsFolder()].includes(this.folder) ? 'to' : 'from'
		];
		this.senderEmailsString = list.toString(true);
		this.senderClearEmailsString = list.map(email => email?.email).filter(email => email).join(', ');
	}

	/**
	 * @param {FetchJsonMessage} json
	 * @returns {boolean}
	 */
	revivePropertiesFromJson(json) {
		if (super.revivePropertiesFromJson(json)) {
//			this.foundCIDs = isArray(json.FoundCIDs) ? json.FoundCIDs : [];
//			this.attachments(AttachmentCollectionModel.reviveFromJson(json.attachments, this.foundCIDs));
//			this.headers(MimeHeaderCollectionModel.reviveFromJson(json.headers));

			this.computeSenderEmail();

			let value, headers = this.headers();
/*			// These could be by Envelope or MIME
			this.messageId = headers.valueByName('Message-Id');
			this.subject(headers.valueByName('Subject'));
			this.sender = EmailCollectionModel.fromString(headers.valueByName('Sender'));
			this.from = EmailCollectionModel.fromArray(headers.valueByName('From'));
			this.replyTo = EmailCollectionModel.fromArray(headers.valueByName('Reply-To'));
			this.to = EmailCollectionModel.fromArray(headers.valueByName('To'));
			this.cc = EmailCollectionModel.fromArray(headers.valueByName('Cc'));
			this.bcc = EmailCollectionModel.fromArray(headers.valueByName('Bcc'));
			this.inReplyTo = headers.valueByName('In-Reply-To');

			this.deliveredTo = EmailCollectionModel.fromString(headers.valueByName('Delivered-To'));
*/
			// Priority
			value = headers.valueByName('X-MSMail-Priority')
				|| headers.valueByName('Importance')
				|| headers.valueByName('X-Priority');
			if (value) {
				if (/[h12]/.test(value[0])) {
					this.priority = 1;
				} else if (/[l45]/.test(value[0])) {
					this.priority = 5;
				}
			}

			// Unsubscribe links
			if (value = headers.valueByName('List-Unsubscribe')) {
				this.unsubsribeLinks(value.split(',').map(
					link => link.replace(/^[ <>]+|[ <>]+$/g, '')
				));
			}

			if (headers.valueByName('X-Virus')) {
				this.hasVirus = true;
			}
			if (value = headers.valueByName('X-Virus-Status')) {
				if (value.includes('infected')) {
					this.hasVirus = true;
				} else if (value.includes('clean')) {
					this.hasVirus = false;
				}
			}
/*
			if (value = headers.valueByName('X-Virus-Scanned')) {
				this.virusScanned(value);
			}

			// https://autocrypt.org/level1.html#the-autocrypt-header
			headers.valuesByName('Autocrypt').forEach(value => {
				this.autocrypt.push(new MimeHeaderAutocryptModel(value));
			});
*/
			return true;
		}
	}

	/**
	 * @return string
	 */
	lineAsCss(flags=1) {
		let classes = [];
		forEachObjectEntry({
			selected: this.selected(),
			checked: this.checked(),
			unseen: this.isUnseen(),
			focused: this.focused(),
			priorityHigh: this.priority === 1,
			withAttachments: !!this.attachments().length,
			// hasChildrenMessage: 1 < this.threadsLen()
		}, (key, value) => value && classes.push(key));
		flags && this.flags().forEach(value => classes.push('msgflag-'+value));
		return classes.join(' ');
	}

	indent() {
		return this.level ? 'margin-left:'+this.level+'em' : null;
	}

	/**
	 * @returns {string}
	 */
	viewRaw() {
		return serverRequestRaw('ViewAsPlain', this.requestHash);
	}

	/**
	 * @returns {string}
	 */
	downloadLink() {
		return serverRequestRaw('Download', this.requestHash);
	}

	/**
	 * @param {Object} excludeEmails
	 * @returns {Array}
	 */
	replyEmails(excludeEmails) {
		const
			result = new Map(),
			unic = excludeEmails || {};
		replyHelper(this.replyTo, unic, result);
		result.size || replyHelper(this.from, unic, result);
		return result.size ? [...result.values()] : [this.to[0]];
	}

	/**
	 * @param {Object} excludeEmails
	 * @returns {Array.<Array>}
	 */
	replyAllEmails(excludeEmails) {
		const
			toResult = new Map(),
			ccResult = new Map(),
			unic = excludeEmails || {};

		replyHelper(this.replyTo, unic, toResult);
		toResult.size || replyHelper(this.from, unic, toResult);

		replyHelper(this.to, unic, toResult);

		replyHelper(this.cc, unic, ccResult);

		return [[...toResult.values()], [...ccResult.values()]];
	}

	viewBody(html) {
		const body = this.body;
		if (body) {
			if (html) {
				let result = msgHtml(this);
				this.hasExternals(result.hasExternals);
				this.hasImages(!!result.hasExternals);
				this.hasTracking(!!result.tracking);
				this.trackingPixels(result.trackingPixels);
				this.linkedData(result.linkedData);
				body.innerHTML = result.html;
				if (!this.isSpam && FolderUserStore.spamFolder() != this.folder) {
					if ('always' === SettingsUserStore.viewImages()) {
						this.showExternalImages();
					}
					if ('match' === SettingsUserStore.viewImages()) {
						this.showExternalImages(1);
					}
				}
			} else {
				body.innerHTML = plainToHtml(
					(this.plain()
						? this.plain()
							.replace(/-----BEGIN PGP (SIGNED MESSAGE-----(\r?\n[^\r\n]+)+|SIGNATURE-----[\s\S]*)/sg, '')
							.trim()
						: htmlToPlain(body.innerHTML || msgHtml(this).html)
					)
				);
				this.hasImages(false);
				this.trackingPixels(0);
			}
			body.classList.toggle('html', html);
			body.classList.toggle('plain', !html);
			this.isHtml(html);
			return true;
		}

	}

	viewHtml() {
		return this.html() && this.viewBody(true);
	}

	viewPlain() {
		return this.viewBody(false);
	}

	swapColors() {
		const cl = this.body?.classList;
		cl && cl.toggle('swapColors');
	}

	/**
	 * @param {boolean=} print = false
	 */
	popupMessage(print) {
		const
			timeStampInUTC = this.dateTimestamp() || 0,
			ccLine = this.cc.toString(),
			bccLine = this.bcc.toString(),
			m = 0 < timeStampInUTC ? new Date(timeStampInUTC * 1000) : null,
			win = open('', 'sm-msg-'+this.requestHash
				,SettingsUserStore.messageNewWindow() ? 'innerWidth=' + elementById('V-MailMessageView').clientWidth : ''
			),
			sdoc = win.document,
			subject = encodeHtml(this.subject()),
			mode = this.isHtml() ? 'div' : 'pre',
			to = `<div>${encodeHtml(i18n('GLOBAL/TO'))}: ${encodeHtml(this.to)}</div>`
				+ (ccLine ? `<div>${encodeHtml(i18n('GLOBAL/CC'))}: ${encodeHtml(ccLine)}</div>` : '')
				+ (bccLine ? `<div>${encodeHtml(i18n('GLOBAL/BCC'))}: ${encodeHtml(bccLine)}</div>` : ''),
			style = getComputedStyle(doc.querySelector('.messageView')),
			prop = property => style.getPropertyValue(property);
		let attachments = '';
		this.attachments.forEach(attachment => {
			// A part of a message parsed here (an attached message, PGP/MIME or
			// S/MIME) keeps the file name its sender wrote
			attachments += `<a href="${encodeHtml(attachment.linkDownload())}">${encodeHtml(attachment.fileName)}</a>`;
		});
		sdoc.write(PreviewHTML
			.replace('<title>', '<title>'+subject)
			// eslint-disable-next-line max-len
			.replace('<body>', `<body style="background-color:${prop('background-color')};color:${prop('color')}"><header><h1>${subject}</h1><time>${encodeHtml(m ? m.format('LLL',0,LanguageStore.hourCycle()) : '')}</time><div>${encodeHtml(this.from)}</div>${to}</header><${mode}>${this.bodyAsHTML()}</${mode}>`)
			.replace('</body>', `<div id="attachments">${attachments}</div></body>`)
		);
		sdoc.close();
		(true === print) && setTimeout(() => win.print(), 100);
	}

	printMessage() {
		this.popupMessage(true);
	}

	/**
	 * @returns {MessageModel}
	 *//*
	clone() {
		let self = new MessageModel();
		// Clone message values
		forEachObjectEntry(this, (key, value) => {
			if (ko.isObservable(value)) {
				ko.isComputed(value) || self[key](value());
			} else if (!isFunction(value)) {
				self[key] = value;
			}
		});
		self.computeSenderEmail();
		return self;
	}*/

	showExternalImages(whitelist) {
		const body = this.body;
		if (body && this.hasImages()) {
			let entries = null;
			if (whitelist) {
				entries = [];
				// +spf, +dkim and +dmarc need a pass for the sender's domain: the
				// first result passing for any domain let a sender with a domain
				// of its own through.
				const from = this.from[0], email = from?.email || '',
					domain = email.slice(email.lastIndexOf('@') + 1).toLowerCase();
				SettingsUserStore.viewImagesWhitelist().trim().split(/[\s\r\n,;]+/g).forEach(rule => {
					rule = rule.split('+');
					rule[0] = rule[0].trim();
					if (rule[0]
					 && (!rule.includes('spf') || authPassed(this.spf, domain))
					 && (!rule.includes('dkim') || 'pass' === from?.dkimStatus)
					 && (!rule.includes('dmarc') || authPassed(this.dmarc, domain, true))
					) {
						entries.push(rule[0]);
					}
				});
				if (email && entries.some(entry => whitelistCovers(entry, email))) {
					entries = null;
				}
			}
			let hasImages = false,
				isValid = src => {
					if (null == entries || entries.some(entry => whitelistCovers(entry, '', src))) {
						return true;
					}
					hasImages = true;
				},
				attr = 'data-x-src',
				src, useProxy = !!SettingsGet('proxyExternalImages');
			body.querySelectorAll('img[' + attr + ']').forEach(node => {
				src = node.getAttribute(attr);
				// An inline image keeps its cid: here for Compose, while its src is
				// already the attachment. Pointing src at the cid:, or at the proxy
				// for it, broke every inline image the moment images were shown.
				if (!src.startsWith('cid:') && isValid(src)) {
					node.src = useProxy ? proxy(src) : src;
				}
			});

			body.querySelectorAll('[data-x-style-url]').forEach(node => {
				JSON.parse(node.dataset.xStyleUrl).forEach(data => {
					if (isValid(data[1])) {
						node.style[data[0]] = "url('" + (useProxy ? proxy(data[1]) : data[1]) + "')"
					}
				});
			});

			this.hasImages(hasImages);
		}
	}

	/**
	 * @returns {string}
	 */
	bodyAsHTML() {
		if (this.body) {
			let clone = this.body.cloneNode(true);
			clone.querySelectorAll('.sm-bq-switcher').forEach(
				node => node.replaceWith(node.lastElementChild)
			);
			return (clone.querySelector('.mail-body') || clone).innerHTML;
		}
		let result = msgHtml(this);
		return result.html || plainToHtml(this.plain());
	}

	async decrypt() {
		const msg = this;
		if (msg.pgpEncrypted() && !msg.pgpDecrypted()) {
			return await msg.pgpDecrypt().then(()=>msg.pgpDecrypted());
		}
		if (msg.smimeEncrypted() && !msg.smimeDecrypted()) {
			return await msg.smimeDecrypt().then(()=>msg.smimeDecrypted());
		}
		return true;
	}
/*
	async decrypted() {
		return msg.pgpDecrypted() || msg.smimeDecrypted());
	}
*/
	async pgpDecrypt() {
		const oMessage = this,
			data = oMessage.pgpEncrypted();
		delete data.error;
		await PgpUserStore.decrypt(oMessage).then(result => {
			if (!result) {
				// TODO: translate
				throw Error('Decryption failed, canceled or not possible');
			}
			oMessage.pgpDecrypted(true);
			if (result.data) {
				// PGP/MIME holds a MIME entity. Inline PGP holds plain text, and
				// parsing it as MIME took form lines like "Name: ..." for headers
				if (/^content-type:/im.test(result.data.split(/\r?\n\r?\n/, 1)[0])) {
					MimeToMessage(result.data, oMessage);
				} else {
					const plain = oMessage.plain();
					oMessage.plain(plain.replace(armoredMessage(plain), () => utf8Text(result.data)));
					oMessage.html('');
				}
				oMessage.html() ? oMessage.viewHtml() : oMessage.viewPlain();
				if (result.signatures?.length) {
					oMessage.pgpSigned({
						signatures: result.signatures,
						success: !!result.signaturesVerified
					});
				}
			}
		})
		.catch(e => {
			// The stack goes to the console, the message only shows the text
			console.error(e);
			data.error = e.message;
		})
		.finally(() => {
			oMessage.pgpEncrypted(data);
		});
	}

	pgpVerify(/*self, event*/) {
		const oMessage = this;
		PgpUserStore.verify(oMessage).then(result => {
			if (result) {
				// Keep partId, sigPartId and micAlg for another verify
				oMessage.pgpSigned({
					...oMessage.pgpSigned(),
					error: null,
					...result
				});
			} else {
				alert('Verification failed or no valid public key found');
			}
/*
			if (result?.success) {
				i18n('CRYPTO/GOOD_SIGNATURE', {
					USER: validKey.user + ' (' + validKey.id + ')'
				});
				message.getText()
			} else {
				const keyIds = arrayLength(signingKeyIds) ? signingKeyIds : null,
					additional = keyIds
						? keyIds.map(item => item?.toHex?.()).filter(v => v).join(', ')
						: '';

				i18n('CRYPTO/ERROR', {
					TYPE: 'OpenPGP',
					ERROR: 'message'
				}) + (additional ? ' (' + additional + ')' : '');
			}
*/
		});
	}

	/**
	 * @param {boolean=} auto true only from the automatic attempt when a message
	 * is opened. Compared against the literal because this is also a knockout
	 * click handler, and knockout hands those the view model as the first
	 * argument, which would otherwise make every manual click look automatic.
	 */
	async smimeDecrypt(auto) {
		const message = this;
		const addresses = message.from.concat(message.to, message.cc, message.bcc).map(item => item.email),
			identity = IdentityUserStore.find(item => addresses.includes(item.email)),
			data = message.smimeEncrypted(); // { partId: "1" }
		if (data && identity) {
			delete data.error;
			let pass, params = { ...data }; // clone
			params.folder = message.folder;
			params.uid = message.uid;
//			params.bodyPart = params.bodyPart?.raw;
			params.certificate = identity.smimeCertificate();
			params.privateKey = identity.smimeKey();
			if (identity.smimeKeyEncrypted()) {
				// Automatic means silent. Passphrases.ask() would raise a dialog
				// when the passphrase is in neither the session nor local storage,
				// and a dialog on every encrypted message opened is worse than the
				// button it replaces. Leave it encrypted and let the user click.
				if (true === auto && !Passphrases.has(identity) && !Passphrases.hasInLocalStorage(identity)) {
					return;
				}
				pass = await Passphrases.ask(identity,
					i18n('SMIME/PRIVATE_KEY_OF', {EMAIL: identity.email}),
					'CRYPTO/DECRYPT'
				);
				if (!pass) {
					return;
				}
				params.passphrase = pass?.password;
			}
			await Remote.post('SMimeDecryptMessage', null, params).then(response => {
				if (response?.Result?.data) {
					message.smimeDecrypted(true);
					// Sent base64 so the raw MIME bytes survive the JSON response,
					// which would otherwise replace anything that is not valid UTF-8.
					// atob gives a byte-per-character string, which is what the MIME
					// parser wants before it applies each part's declared charset.
					MimeToMessage(atob(response.Result.data), message);
					message.html() ? message.viewHtml() : message.viewPlain();
					pass && pass.remember && Passphrases.handle(identity, pass.password);
					if ('signed' in response.Result) {
						message.smimeSigned(response.Result.signed);
					}
				}
			}).catch(e => {
				data.error = e.message
			})
			.finally(() => {
				message.smimeEncrypted(data);
			});
		}
	}

	/**
	 * '' before a verify, 'invalid', 'trusted' when the certificate is trusted
	 * (a CA or the user's store) and issued to the From address, otherwise
	 * 'unverified': a valid signature, but by someone not shown to be the sender.
	 */
	smimeSignatureState() {
		const signed = this.smimeSigned(),
			from = this.from[0]?.email?.toLowerCase();
		if (null == signed?.success) {
			return '';
		}
		if (!signed.success) {
			return 'invalid';
		}
		return signed.trust && from && signed.signers?.some(email => email.toLowerCase() === from)
			? 'trusted' : 'unverified';
	}

	smimeSignerNotVerified() {
		return i18n('SMIME/SIGNER_NOT_VERIFIED', {SIGNER: this.smimeSigned()?.signers?.join(', ') || '?'});
	}

	smimeVerify(/*self, event*/) {
		const message = this,
			data = message.smimeSigned(); // { partId: "1", micAlg: "pgp-sha256" }
		if (data) {
			const params = { ...data }; // clone
			params.folder = message.folder;
			params.uid = message.uid;
			params.bodyPart = data.bodyPart?.raw;
			Remote.post('SMimeVerifyMessage', null, params).then(response => {
				if (response?.Result) {
					if (response.Result.body) {
						// base64, as with decrypt above
						MimeToMessage(atob(response.Result.body), message);
						message.html() ? message.viewHtml() : message.viewPlain();
					}
					data.success = response.Result.success;
					data.trust = response.Result.trust;
					data.signers = response.Result.signers;
					message.smimeSigned(data);
				}
			});
		}
	}
}
