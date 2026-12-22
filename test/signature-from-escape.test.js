'use strict';
// Run with: node --test test/signature-from-escape.test.js
//
// {{FROM}} and {{FROM-FULL}} in a signature stand for the sender of the
// message replied to. The name went into an HTML signature as markup, so a
// sender named "<meta http-equiv=refresh ...>" put that into the compose
// editor on this origin and into the reply; and $& or $' in a name were taken
// as replacement patterns.
//
// The real statements and the real encodeHtml are sliced out of the sources.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const read = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const htmlSrc = read('dev/Common/Html.js'), composeSrc = read('dev/View/Popup/Compose.js');

const start = composeSrc.indexOf('\t\t\t\tif (fromLine) {');
const end = composeSrc.indexOf('\n\t\t\t\t}\n', start);
const encode = 'const ' + htmlSrc.match(/^\thtmlre = .*,$/m)[0].trim() + ' '
	+ htmlSrc.match(/^\thtmlmap = \{[\s\S]*?^\t\},$/m)[0].trim() + ' '
	+ htmlSrc.split('\n').find(l => l.includes('encodeHtml = text =>')).trim().replace(/,$/, ';');

const sign = (signature, fromLine, isHtml) => {
	assert.ok(start !== -1 && end !== -1, 'no {{FROM}} replacement in setSignature()');
	return new Function('signature', 'fromLine', 'isHtml',
		`${encode} ${composeSrc.slice(start, end)} } return signature;`)(signature, fromLine, isHtml);
};

test('the sender\'s name is text in an HTML signature', () => {
	const name = '"<meta http-equiv=refresh content=0,url=https://evil.example/>" <a@evil.example>';
	const out = sign('<b>Hi {{FROM-FULL}}</b>', name, true);
	assert.ok(!out.includes('<meta'), out);
	assert.match(out, /^<b>Hi &quot;&lt;meta http-equiv=refresh/);
});

test('plain signatures and replacement patterns', () => {
	assert.strictEqual(sign('Hi {{FROM}}', 'a&b <c@example.org>', false), 'Hi a&b <c@example.org>');
	assert.strictEqual(sign('Hi {{FROM}}', '"$& $\'" <c@example.org>', false), 'Hi "$& $\'" <c@example.org>');
});
