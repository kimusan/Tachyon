'use strict';
// Run with: node --test test/mime-part-without-head.test.js
//
// A MIME part with no blank line after its headers has no head at all, and
// ParseMime() passed undefined to isHead(), which threw: the whole message,
// often a decrypted PGP/MIME one, could not be shown. (SnappyMail 8428b7e48)
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { rollup } = require('rollup');

const dev = path.join(__dirname, '..', 'dev');
// dev/prototype.js polyfills this in the browser; node 20 lacks it too
RegExp.escape ||= s => String(s).replace(/[\\^$*+?.()|[\]{}]/g, '\\$&');

async function parseMime() {
	const bundle = await rollup({
		input: path.join(dev, 'Mime/Parser.js'),
		plugins: [{
			name: 'dev-paths',
			resolveId: id => /^[A-Z]\w*\//.test(id) ? path.join(dev, id + '.js') : null
		}],
		onwarn: () => {}
	});
	const { output } = await bundle.generate({ format: 'cjs', exports: 'named' });
	const module = { exports: {} };
	new Function('module', 'exports', output[0].code)(module, module.exports);
	return module.exports.ParseMime;
}

test('a part without a blank line after its headers parses', async () => {
	const ParseMime = await parseMime();
	const message = [
		'Content-Type: multipart/mixed; boundary="b"',
		'',
		'--b',
		'Content-Type: text/plain',
		'',
		'Hello',
		'--b',
		'just a line, no headers and no blank line',
		'--b--',
		''
	].join('\r\n');
	let struct;
	assert.doesNotThrow(() => { struct = ParseMime(message); });
	assert.strictEqual(struct.getByContentType('text/plain')?.body?.trim(), 'Hello');
});
