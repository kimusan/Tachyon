'use strict';
// Run with: node --test test/passphrase-ask-cancel.test.js
//
// Cancelling the passphrase dialog gives null, and Passphrases.ask() then read
// pass.rememberPermanent and threw, where its callers expect null for
// "cancelled". (SnappyMail 11ca92685)
//
// The real Passphrases.js, bundled with rollup; the dialog, the settings store,
// Common/Globals and localStorage are stand-ins.
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { rollup } = require('rollup');

const dev = path.join(__dirname, '..', 'dev');
const stubs = {
	'View/Popup/Ask': 'export const AskPopupView = { password: async () => globalThis.dialogAnswer };',
	'Stores/User/Settings': 'export const SettingsUserStore = { keyPassForget: () => 0 };',
	'../Common/Globals': 'export const SettingsGet = () => null;'
};

async function load() {
	const bundle = await rollup({
		input: path.join(dev, 'Storage/Passphrases.js'),
		plugins: [{
			name: 'dev-paths',
			resolveId: (id, importer) => stubs[id] ? '\0' + id
				: /^[A-Z]\w*\//.test(id) ? path.join(dev, id + '.js')
				: importer && id.startsWith('.') ? path.join(path.dirname(importer), id.replace(/(\.js)?$/, '.js'))
				: null,
			load: id => id.startsWith('\0') ? stubs[id.slice(1)] : null
		}],
		onwarn: () => {}
	});
	const { output } = await bundle.generate({ format: 'cjs', exports: 'named' });
	const module = { exports: {} };
	globalThis.window ||= globalThis;
	const store = new Map();
	globalThis.localStorage ||= {
		getItem: k => store.get(k) ?? null,
		setItem: (k, v) => store.set(k, String(v)),
		removeItem: k => store.delete(k)
	};
	new Function('module', 'exports', output[0].code)(module, module.exports);
	return module.exports.Passphrases;
}

test('a cancelled dialog comes back as null', async () => {
	const Passphrases = await load();
	const key = { id: 'ABCDEF0123456789', forgetPass() {} };
	globalThis.dialogAnswer = null;
	assert.strictEqual(await Passphrases.ask(key, 'Passphrase?', 'OK'), null);
	globalThis.dialogAnswer = { password: 'secret', rememberPermanent: false };
	assert.deepStrictEqual(await Passphrases.ask(key, 'Passphrase?', 'OK'), globalThis.dialogAnswer);
});
