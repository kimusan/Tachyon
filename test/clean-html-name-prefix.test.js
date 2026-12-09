'use strict';
// Run with: node --test test/clean-html-name-prefix.test.js
//
// cleanHtml() allows the name attribute, and the message is rendered into the
// app's own document. <img name="createElement"> then becomes
// document.createElement (named properties of Document hide its methods), and
// <a name="addEventListener"> does the same on window, so the app breaks for
// as long as the message is shown. Names get a msg- prefix, like classes.
//
// There is no DOM in node, so the statement is sliced out of Html.js and run
// against a stand-in element.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const html = fs.readFileSync(path.join(__dirname, '..', 'dev/Common/Html.js'), 'utf8');

const start = html.indexOf("value = getAttribute('name');");
const end = html.indexOf('\n', html.indexOf("setAttribute('name',", start));

const prefixed = name => {
	const attrs = new Map(null == name ? [] : [['name', name]]);
	new Function('getAttribute', 'setAttribute', 'let value;' + html.slice(start, end))(
		key => attrs.has(key) ? attrs.get(key).trim() : '',
		(key, value) => attrs.set(key, value)
	);
	return attrs.get('name');
};

test('cleanHtml() rewrites the name attribute', () => {
	assert.notStrictEqual(start, -1, 'no name prefix found in dev/Common/Html.js');
	assert.ok(start < html.indexOf("if ('A' === name) {"), 'the prefix is not inside cleanHtml()\'s attribute pass');
});

test('names get a msg- prefix', () => {
	assert.strictEqual(prefixed('createElement'), 'msg-createElement');
	assert.strictEqual(prefixed('addEventListener'), 'msg-addEventListener');
	assert.strictEqual(prefixed('top'), 'msg-top');
});

test('a prefixed name is not prefixed again, no name stays without one', () => {
	assert.strictEqual(prefixed('msg-top'), 'msg-top');
	assert.strictEqual(prefixed(undefined), undefined);
	assert.strictEqual(prefixed(''), '');
});
