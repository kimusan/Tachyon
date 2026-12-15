'use strict';
// Run with: node --test test/pgp-inline-decrypt.test.js
//
// Inline PGP from a web form (#265). Decryption only started when the body
// began with the armored block, so a form that put its own lines around it got
// "Not armored text". And the decrypted text went through the MIME parser,
// which took form lines such as "Name: ..." above a blank line for headers and
// left the body empty. The helpers are read from the source, as Pgp.js and
// Message.js pull in the whole store layer.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const read = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const pgp = read('dev/Stores/User/Pgp.js');
const message = read('dev/Model/Message.js');

const armoredMessage = eval(pgp.match(/armoredMessage = (text =>[\s\S]+?\?\.\[0\]),/)[1]);
const utf8Text = eval(message.match(/utf8Text = (data => \{[\s\S]+?\n\t\}),/)[1]);

const block = '-----BEGIN PGP MESSAGE-----\r\n\r\nwV4D\r\n=abcd\r\n-----END PGP MESSAGE-----';

test('the armored block is found between other text', () => {
	assert.strictEqual(armoredMessage('Contact form\r\n\r\n' + block + '\r\n-- \r\nWordPress'), block);
	assert.strictEqual(armoredMessage(block), block);
	assert.strictEqual(armoredMessage('no block here'), undefined);
	assert.match(pgp, /const armoredText = armoredMessage\(message\.plain\(\)\);/,
		'decrypt no longer takes the block out of the body');
});

test('decrypted inline text is not parsed as MIME', () => {
	assert.match(message,
		/if \(\/\^content-type:\/im\.test\(result\.data\.split\(\/\\r\?\\n\\r\?\\n\/, 1\)\[0\]\)\) \{\s*MimeToMessage\(result\.data, oMessage\);/,
		'every decrypted text goes through MimeToMessage again, so form lines become headers');
	assert.match(message, /plain\.replace\(armoredMessage\(plain\), \(\) => utf8Text\(result\.data\)\)/,
		'the decrypted text no longer replaces the block in the body');
});

test('OpenPGP.js bytes are decoded as UTF-8, GnuPG text is kept', () => {
	// OpenPGP.js: one character per byte
	assert.strictEqual(utf8Text(String.fromCharCode(...Buffer.from('Grüße'))), 'Grüße');
	// GnuPG: already a decoded string, Latin-1 range only
	assert.strictEqual(utf8Text('Grüße'), 'Grüße');
	// and outside it
	assert.strictEqual(utf8Text('Zoë 😀'), 'Zoë 😀');
});
