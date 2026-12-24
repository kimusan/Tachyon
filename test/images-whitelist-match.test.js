'use strict';
// Run with: node --test test/images-whitelist-match.test.js
//
// With "Whitelist or ask", the entries were matched anywhere in the sender's
// address and the image URLs: "://cdn.bank.example" took
// https://cdn.bank.example.evil.example/, and "bank.example" a sender at
// bank.example.evil.example, which then loaded every image. An entry now
// stands for an address, a domain or a host.
//
// +spf, +dkim and +dmarc took the first result's status, whatever domain it
// passed for: a sender signing with a domain of its own, under someone else's
// From, passed them. They need a pass for the From domain now.
//
// There is no DOM in node, so the helpers are sliced out of Message.js.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const src = fs.readFileSync(path.join(__dirname, '..', 'dev/Model/Message.js'), 'utf8');
const helpers = src.match(/^\tinDomain = [\s\S]*?^\twhitelistCovers = [\s\S]*?^\t},$/m);
const { covers, passed } = helpers ? new Function('location',
	`const ${helpers[0].trim().replace(/,$/, ';')} return { covers: whitelistCovers,`
	+ ` passed: 'undefined' === typeof authPassed ? null : authPassed };`
)({ href: 'https://mail.example/' }) : {};

test('showExternalImages() uses whitelistCovers()', () => {
	assert.ok(covers, 'no whitelistCovers() in dev/Model/Message.js');
	assert.match(src, /entries\.some\(entry => whitelistCovers\(entry, email\)\)/);
	assert.match(src, /entries\.some\(entry => whitelistCovers\(entry, '', src\)\)/);
});

test('senders', () => {
	assert.ok(covers('news@bank.example', 'News@Bank.example'));
	assert.ok(covers('@bank.example', 'news@bank.example'));
	assert.ok(covers('bank.example', 'news@mail.bank.example'));
	for (const [entry, email] of [
		['news@bank.example', 'xnews@bank.example'],
		['bank.example', 'bank.example@evil.example'],
		['bank.example', 'news@bank.example.evil.example'],
		['@bank.example', 'news@evilbank.example'],
		['://cdn.bank.example', 'news@cdn.bank.example'],
		['https://cdn.bank.example', 'news@cdn.bank.example']
	]) {
		assert.ok(!covers(entry, email), `${entry} took ${email}`);
	}
});

test('image URLs', () => {
	assert.ok(covers('://cdn.bank.example', '', 'https://cdn.bank.example/p.gif'));
	assert.ok(covers('://cdn.bank.example', '', '//cdn.bank.example/p.gif'));
	assert.ok(covers('bank.example', '', 'https://img.bank.example/p.gif'));
	assert.ok(covers('://cdn.bank.example/news', '', 'https://cdn.bank.example/news/p.gif'));
	assert.ok(covers('https://cdn.bank.example', '', 'https://cdn.bank.example/p.gif'));
	assert.ok(covers('http://cdn.bank.example/news', '', 'https://cdn.bank.example/news/p.gif'));
	for (const [entry, url] of [
		['://cdn.bank.example', 'https://cdn.bank.example.evil.example/p.gif'],
		['://cdn.bank.example', 'https://evil.example/?://cdn.bank.example'],
		['://cdn.bank.example', 'https://img.cdn.bank.example/p.gif'],
		['bank.example', 'https://evilbank.example/p.gif'],
		['://cdn.bank.example/news', 'https://cdn.bank.example/other/p.gif'],
		['https://cdn.bank.example', 'https://cdn.bank.example.evil.example/p.gif'],
		['https://cdn.bank.example', 'https://img.cdn.bank.example/p.gif'],
		['news@bank.example', 'https://bank.example/p.gif']
	]) {
		assert.ok(!covers(entry, '', url), `${entry} took ${url}`);
	}
});

test('authentication results count for the sender\'s domain only', () => {
	assert.ok(passed, 'no authPassed() in dev/Model/Message.js');
	assert.match(src, /'pass' === from\?\.dkimStatus/, '+dkim does not use the per-address DKIM status');
	assert.ok(passed([['pass', 'bounce@bank.example']], 'bank.example'));
	assert.ok(passed([['pass', 'mail.bank.example']], 'bank.example'));
	assert.ok(passed([['fail', 'evil.example'], ['pass', 'bank.example']], 'bank.example', true));
	assert.ok(!passed([['pass', 'evil.example']], 'bank.example'));
	assert.ok(!passed([['pass', '']], 'bank.example'));
	assert.ok(!passed([['pass', 'mail.bank.example']], 'bank.example', true));
	assert.ok(!passed([['pass', 'bank.example.evil.example']], 'bank.example'));
});
