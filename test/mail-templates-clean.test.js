'use strict';
// Run with: node --test test/mail-templates-clean.test.js
//
// A template's HTML goes into the composer, which sits in the app's own page
// and only cleans pastes. The plugin has to run it through cleanHtml() first,
// like a received message. There is no DOM in node, so the plugin script runs
// against stand-ins for rl, ko and the template element.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plugins/mail-templates/js/MailTemplates.js'), 'utf8');

const run = async (body, editorIsHtml = true) => {
	let popup = null, handler = null, written = null;
	const observable = v => { const f = x => (x === undefined ? v : (v = x)); return f; };
	const rl = {
		i18n: k => k,
		pluginRemoteRequest: (cb, action) => cb(0, { Result: 'MailTemplateGet' === action ? { body } : { templates: [] } }),
		pluginPopupView: class { constructor() { popup = this; } static showModal() { new this(); } close() {} },
		addComposeButton: () => {},
		Utils: {
			cleanHtml: html => ({ html: 'CLEANED[' + html + ']' }),
			plainToHtml: t => 'P[' + t + ']',
			htmlToPlain: h => 'T[' + h + ']'
		}
	};
	const document = {
		createElement: () => {
			let inner = '';
			return {
				set innerHTML(v) { inner = v; },
				get innerHTML() { return inner; },
				content: { querySelectorAll: () => [] }
			};
		}
	};
	vm.runInNewContext(source, {
		window: { rl }, ko: { observable, observableArray: observable }, document,
		addEventListener: (name, fn) => { handler = fn; }
	});
	const compose = {
		viewModelTemplateID: 'PopupsCompose',
		subject: observable('x'),
		editor: fn => fn({
			isHtml: () => editorIsHtml,
			getData: () => '<p>sig</p>',
			setHtml: h => { written = h; },
			setPlain: t => { written = t; }
		})
	};
	handler({ detail: compose });
	compose.mailTemplates();
	popup.insert({ uid: 1, subject: 's' });
	await new Promise(r => setTimeout(r, 10));
	return written;
};

test('HTML templates are cleaned before they reach the editor', async () => {
	const out = await run(':HTML:<meta http-equiv="refresh" content="0;url=https://x"><b>Hi</b>');
	assert.strictEqual(out, 'CLEANED[<meta http-equiv="refresh" content="0;url=https://x"><b>Hi</b>]<p>sig</p>');
});

test('plain templates still go through plainToHtml', async () => {
	assert.strictEqual(await run('Hi'), 'P[Hi]<p>sig</p>');
});
