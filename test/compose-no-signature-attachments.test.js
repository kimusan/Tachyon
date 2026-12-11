'use strict';
// Run with: node --test test/compose-no-signature-attachments.test.js
//
// Forward, edit as new and drafts copied the original's detached signature
// (application/pgp-signature, application/pkcs7-signature) into the new
// message as an attachment, where it signs nothing. (SnappyMail 11cddc9a9)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const src = fs.readFileSync(path.join(__dirname, '..', 'dev/View/Popup/Compose.js'), 'utf8');
const line = src.match(/^const isDetachedSignature = .*$/m);
const isDetachedSignature = line && new Function(line[0] + ' return isDetachedSignature;')();

test('attachments taken over from the original skip detached signatures', () => {
	assert.ok(line, 'no isDetachedSignature() in dev/View/Popup/Compose.js');
	const prepare = src.slice(src.indexOf('prepareMessageAttachments(message, type) {'));
	assert.match(prepare, /if \(\(!reply \|\| item\.isLinked\(\)\) && !isDetachedSignature\(item\.mimeType\)\)/);
});

test('detached signatures are recognised, other types are not', () => {
	for (const type of ['application/pgp-signature', 'application/pkcs7-signature', 'application/x-pkcs7-signature', 'Application/PGP-Signature']) {
		assert.strictEqual(isDetachedSignature(type), true, type);
	}
	for (const type of ['application/pdf', 'application/pkcs7-mime', 'application/pgp-keys', '', undefined]) {
		assert.strictEqual(isDetachedSignature(type), false, String(type));
	}
});
