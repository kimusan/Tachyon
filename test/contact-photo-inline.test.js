'use strict';
// Run with: node --test test/contact-photo-inline.test.js
//
// A contact's PHOTO went into <img src> as given. A vCard with a URL there
// (imported, or synced from a shared address book) made the browser, or the
// image proxy, fetch it whenever the contact was opened: a tracking pixel
// without the consent remote content in mail needs. Only data:image/ photos
// are shown now; the vCard keeps whatever it had.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'dev/Model/Contact.js'), 'utf8');
const tpl = fs.readFileSync(path.join(root, 'tachyon/v/0.0.0/app/templates/Views/User/PopupsContacts.html'), 'utf8');

const line = js.match(/^const inlinePhoto = .*$/m);
const inlinePhoto = line && new Function(line[0] + ' return inlinePhoto;')();

test('the contact view shows the photo through the inline-only filter', () => {
	assert.ok(line, 'no inlinePhoto() in dev/Model/Contact.js');
	assert.match(js, /photoSrc: \(\) => inlinePhoto\(this\.photo\(\)\)/);
	const img = tpl.match(/<img[^>]*contact|<div class="contact-photo">\s*<img[^>]*>/);
	assert.ok(img, 'no contact photo <img> in PopupsContacts.html');
	assert.match(img[0], /src: photoSrc/);
	assert.doesNotMatch(img[0], /src: photo\b(?!Src)/);
});

test('data:image/ photos are shown', () => {
	assert.strictEqual(inlinePhoto('data:image/jpeg;base64,AAAA'), 'data:image/jpeg;base64,AAAA');
	assert.strictEqual(inlinePhoto('DATA:image/png;base64,AAAA'), 'DATA:image/png;base64,AAAA');
});

test('URLs and anything else are not', () => {
	for (const value of [
		'https://tracker.example/p.gif',
		'http://tracker.example/p.gif',
		'?/ProxyExternal/aHR0cHM6Ly90cmFja2VyLmV4YW1wbGU',
		'//tracker.example/p.gif',
		'data:text/html,x',
		' data:image/png;base64,AAAA',
		null, undefined, ''
	]) {
		assert.strictEqual(inlinePhoto(value), '', String(value));
	}
});
