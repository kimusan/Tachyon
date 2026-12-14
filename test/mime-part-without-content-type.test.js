'use strict';
// Run with: node --test test/mime-part-without-content-type.test.js
//
// MimeToMessage() (decrypted PGP/MIME and S/MIME messages) read the
// Content-Type of every part, so a part without one threw a TypeError and the
// message could not be shown; a multipart/signed part without a protocol threw
// the same way. (SnappyMail fec4c33c0)
//
// The real Mime/Utils.js and MIME parser, bundled with rollup; the attachment
// and address models and the PGP store are stand-ins.
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { rollup } = require('rollup');

const dev = path.join(__dirname, '..', 'dev');
// dev/prototype.js polyfills this in the browser; node 20 lacks it too
RegExp.escape ||= s => String(s).replace(/[\\^$*+?.()|[\]{}]/g, '\\$&');

const stubs = {
	'Model/Attachment': `export class AttachmentModel {
		contentId() { return this.cId; } isInline() {} isLinked() {}
	}`,
	'Common/File': 'export const FileInfo = { getType: () => "unknown" };',
	'Stores/User/Pgp': 'export const BEGIN_PGP_MESSAGE = "-----BEGIN PGP MESSAGE-----";',
	'Model/Email': 'export class EmailModel { constructor(email, name) { this.email = email; this.name = name; } }'
};

async function load() {
	const bundle = await rollup({
		input: path.join(dev, 'Mime/Utils.js'),
		plugins: [{
			name: 'dev-paths',
			resolveId: id => stubs[id] ? '\0' + id : /^[A-Z]\w*\//.test(id) ? path.join(dev, id + '.js') : null,
			load: id => id.startsWith('\0') ? stubs[id.slice(1)] : null
		}],
		onwarn: () => {}
	});
	const { output } = await bundle.generate({ format: 'cjs', exports: 'named' });
	const module = { exports: {} };
	new Function('module', 'exports', output[0].code)(module, module.exports);
	return module.exports.MimeToMessage;
}

const observable = value => function (v) { return arguments.length ? (value = v) : value; };
const message = () => ({
	subject: observable(''), plain: observable(''), html: observable(''),
	pgpSigned: observable(null), smimeSigned: observable(null),
	from: [], to: [], attachments: []
});

const mime = parts => [
	'Content-Type: multipart/mixed; boundary="b"',
	'Subject: decrypted',
	'',
	...parts.flatMap(part => ['--b', ...part]),
	'--b--',
	''
].join('\r\n');

test('an attachment without a Content-Type', async () => {
	const MimeToMessage = await load(), msg = message();
	assert.doesNotThrow(() => MimeToMessage(mime([
		['Content-Type: text/plain', '', 'Hello'],
		['Content-Disposition: attachment; filename="notes.bin"', '', 'data']
	]), msg));
	assert.strictEqual(msg.plain().trim(), 'Hello');
	assert.strictEqual(msg.attachments.length, 1);
	assert.strictEqual(msg.attachments[0].mimeType, 'application/octet-stream');
	assert.strictEqual(msg.attachments[0].fileName, 'notes.bin');
});

test('a part without any headers, and multipart/signed without a protocol', async () => {
	const MimeToMessage = await load(), msg = message();
	assert.doesNotThrow(() => MimeToMessage(mime([
		['Content-Type: text/plain', '', 'Hello'],
		['X-Nothing: here', '', 'no type at all'],
		['Content-Type: multipart/signed; boundary="s"', '', '--s', 'Content-Type: text/plain', '', 'signed', '--s--']
	]), msg));
	assert.strictEqual(msg.plain().trim(), 'Hello');
	assert.strictEqual(msg.pgpSigned(), null);
	assert.strictEqual(msg.smimeSigned(), null);
});
