'use strict';
// Run with: node --test test/ics-viewer-late-attachments.test.js
//
// ics-viewer looked for the invitation in a message's attachments the moment
// the message was shown. A message is shown before its body is fetched
// (populateMessageBody), so the attachments were not there yet and the event
// panel never appeared for most invitations. It now looks again when they
// arrive, and ignores a result for a message no longer shown.
// (SnappyMail 81bde353f)
//
// The plugin runs here against small stand-ins for knockout and the page.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const dir = path.join(__dirname, '..', 'plugins/ics-viewer');

const observable = initial => {
	let value = initial;
	const subs = new Set();
	const o = function (v) {
		if (!arguments.length) return value;
		value = v;
		[...subs].forEach(fn => fn(v));
	};
	o.subscribe = fn => { subs.add(fn); return { dispose: () => subs.delete(fn) }; };
	o.subscriberCount = () => subs.size;
	return o;
};

const ICS = 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:test\r\nBEGIN:VEVENT\r\nUID:1\r\nDTSTAMP:20261211T100000Z\r\n'
	+ 'DTSTART:20261212T100000Z\r\nDTEND:20261212T110000Z\r\nSUMMARY:Planning\r\nORGANIZER:mailto:alice@example.com\r\n'
	+ 'END:VEVENT\r\nEND:VCALENDAR\r\n';

function load() {
	let listener;
	const context = {
		console: { dir() {}, error() {}, log() {} },
		addEventListener: (name, fn) => { listener = fn; },
		document: { getElementById: () => ({ content: { querySelector: () => ({ after() {} }) } }) },
		Element: { fromHTML: () => ({}) },
		ko: { observable },
		windowVTIMEZONEs: {},
		Date, Promise, Intl
	};
	context.window = context;
	context.rl = { fetch: () => Promise.resolve({ status: 200, text: () => Promise.resolve(ICS) }) };
	vm.createContext(context);
	vm.runInContext(fs.readFileSync(path.join(dir, 'ical.js'), 'utf8'), context);
	vm.runInContext(fs.readFileSync(path.join(dir, 'message.js'), 'utf8'), context);
	context.Date.prototype.format = function () { return this.toISOString(); };
	const view = { viewModelTemplateID: 'MailMessageView', message: observable(null) };
	listener({ detail: view });
	return view;
}

const message = () => ({ attachments: observable([]), linkedData: observable([]) });
const invitation = { mimeType: 'text/calendar', fileName: 'invite.ics', download: 'x', linkDownload: () => 'x' };
const settle = () => new Promise(resolve => setTimeout(resolve, 20));

test('an invitation that arrives with the body is shown', async () => {
	const view = load(), msg = message();
	view.message(msg);
	assert.strictEqual(view.ICSViewer(), null);
	msg.attachments([invitation]);
	await settle();
	assert.strictEqual(view.ICSViewer()?.SUMMARY, 'Planning');
	assert.strictEqual(msg.attachments.subscriberCount(), 0, 'still listening after it was found');
});

test('an invitation already there is shown too', async () => {
	const view = load(), msg = message();
	msg.attachments([invitation]);
	view.message(msg);
	await settle();
	assert.strictEqual(view.ICSViewer()?.SUMMARY, 'Planning');
});

test('a message no longer shown does not put its event up', async () => {
	const view = load(), first = message(), second = message();
	view.message(first);
	view.message(second);
	first.attachments([invitation]);
	await settle();
	assert.strictEqual(view.ICSViewer(), null);
	assert.strictEqual(first.attachments.subscriberCount(), 0, 'the old message is still listened to');
});
