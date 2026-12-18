'use strict';
// Run with: node --test test/autocrypt-import.test.js
//
// Replying to a message imported the key in its Autocrypt header without
// asking, whatever it was: a key for an address other than the sender's, a
// key with user IDs for other people's addresses, even a private key. So any
// sender could plant a key that then verified mail forged in someone else's
// name, or a private key whose user ID ends up in the passphrase prompt.
//
// autocryptPublicKey() from dev/Stores/User/OpenPGP.js and the real
// MimeHeaderAutocryptModel, with the vendored openpgp.js.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const openpgp = new Function(fs.readFileSync(path.join(root, 'vendors/openpgp-5/dist/openpgp.js'), 'utf8')
	+ '\nreturn openpgp;')();
const IDN = { toASCII: s => s };

const store = fs.readFileSync(path.join(root, 'dev/Stores/User/OpenPGP.js'), 'utf8');
const helper = store.match(/^export const autocryptPublicKey = [\s\S]*?^};$/m);
const autocryptPublicKey = (loaded = true) => new Function('openpgp', 'IDN', 'loaded',
	helper[0].replace(/^export /, '') + ' return autocryptPublicKey;')(openpgp, IDN, () => loaded);

const MimeHeaderAutocryptModel = new Function(
	fs.readFileSync(path.join(root, 'dev/Model/MimeHeaderAutocrypt.js'), 'utf8').replace(/^export /m, '')
	+ '\nreturn MimeHeaderAutocryptModel;')();

// An Autocrypt header carries the key as base64 without armor or checksum
const header = (addr, armored) => 'addr=' + addr + '; keydata='
	+ armored.split('\n\n')[1].split('\n').filter(line => line && !/^[=-]/.test(line)).join(' ');

const key = async (...emails) => openpgp.generateKey({
	type: 'ecc', curve: 'curve25519', format: 'object',
	userIDs: emails.map(email => ({ name: 'x', email }))
});

const fromHeader = async (value, senders, loaded) => {
	const autocrypt = new MimeHeaderAutocryptModel(value);
	return autocryptPublicKey(loaded)(autocrypt.pem(), autocrypt.addr, senders);
};

test('the sender\'s own public key is imported', async () => {
	assert.ok(helper, 'no autocryptPublicKey() in dev/Stores/User/OpenPGP.js');
	const { publicKey } = await key('alice@example.com');
	const armored = await fromHeader(header('alice@example.com', publicKey.armor()), ['Alice@Example.com']);
	assert.ok(armored, 'not imported');
	const imported = await openpgp.readKey({ armoredKey: armored });
	assert.strictEqual(imported.isPrivate(), false);
	assert.strictEqual(imported.getFingerprint(), publicKey.getFingerprint());
});

test('a key for an address other than the sender\'s is not imported', async () => {
	const { publicKey } = await key('ceo@victim.example');
	assert.strictEqual(await fromHeader(header('ceo@victim.example', publicKey.armor()), ['x@attacker.example']),
		undefined);
});

test('a key with a user ID for another address is not imported', async () => {
	const { publicKey } = await key('x@attacker.example', 'ceo@victim.example');
	assert.strictEqual(await fromHeader(header('x@attacker.example', publicKey.armor()), ['x@attacker.example']),
		undefined);
});

test('a private key is not imported', async () => {
	const { privateKey } = await key('x@attacker.example');
	const autocrypt = new MimeHeaderAutocryptModel(header('x@attacker.example', privateKey.armor()));
	const read = await openpgp.readKey({ armoredKey: autocrypt.pem() });
	assert.strictEqual(read.isPrivate(), true, 'openpgp.js reads it as a private key despite the PUBLIC armor');
	assert.strictEqual(await autocryptPublicKey()(autocrypt.pem(), autocrypt.addr, ['x@attacker.example']),
		undefined);
});

test('nothing is imported without OpenPGP.js to check the key', async () => {
	const { publicKey } = await key('alice@example.com');
	assert.strictEqual(await fromHeader(header('alice@example.com', publicKey.armor()), ['alice@example.com'], false),
		undefined);
});
