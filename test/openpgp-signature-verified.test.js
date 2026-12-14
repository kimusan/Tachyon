'use strict';
// Run with: node --test test/openpgp-signature-verified.test.js
//
// OpenPGP.js lists a signature whether or not it checks out; whether it does
// is in the signature's verified promise. Verify and decrypt took any listed
// signature as valid, so a tampered message, or one signed with another key,
// showed as signed by the sender. (SnappyMail f6e13273f)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const store = fs.readFileSync(path.join(root, 'dev/Stores/User/OpenPGP.js'), 'utf8');
const model = fs.readFileSync(path.join(root, 'dev/Model/Message.js'), 'utf8');
const openpgp = new Function(fs.readFileSync(path.join(root, 'vendors/openpgp-5/dist/openpgp.js'), 'utf8')
	+ '\nreturn openpgp;')();

const helper = store.match(/^export const signaturesVerified = [\s\S]*?^};$/m);
const signaturesVerified = helper && new Function(helper[0].replace(/^export /, '') + ' return signaturesVerified;')();

const key = async name => (await openpgp.generateKey({ type: 'ecc', curve: 'curve25519', userIDs: [{ name }], format: 'object' }));

test('verify and decrypt take the result from the signatures\' verified promise', () => {
	assert.ok(helper, 'no signaturesVerified() in dev/Stores/User/OpenPGP.js');
	assert.doesNotMatch(store, /success: result && !!result\.signatures\.length/);
	assert.match(store, /success: await signaturesVerified\(result\?\.signatures\)/);
	assert.match(store, /result\.signaturesVerified = await signaturesVerified\(result\.signatures\)/);
	assert.doesNotMatch(model, /success: !!result\.signatures\.length/);
	assert.match(model, /success: !!result\.signaturesVerified/);
});

test('a good signature verifies, a tampered or foreign one does not', async () => {
	const alice = await key('Alice'), mallory = await key('Mallory');
	const signed = await openpgp.sign({
		message: await openpgp.createCleartextMessage({ text: 'Pay Bob 10 EUR' }),
		signingKeys: alice.privateKey
	});
	const verify = async (armored, verificationKeys) => openpgp.verify({
		message: await openpgp.readCleartextMessage({ cleartextMessage: armored }),
		verificationKeys
	});

	const good = await verify(signed, alice.publicKey);
	assert.strictEqual(await signaturesVerified(good.signatures), true);

	const tampered = await verify(signed.replace('10 EUR', '1000 EUR'), alice.publicKey);
	assert.strictEqual(tampered.signatures.length, 1, 'OpenPGP.js lists the signature anyway');
	assert.strictEqual(await signaturesVerified(tampered.signatures), false);

	const foreign = await verify(signed, mallory.publicKey);
	assert.strictEqual(await signaturesVerified(foreign.signatures), false);

	assert.strictEqual(await signaturesVerified([]), false);
	assert.strictEqual(await signaturesVerified(undefined), false);
});
