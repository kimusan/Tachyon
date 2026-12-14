'use strict';
// Run with: node --test test/squire-input-inline.test.js
//
// Squire marks a selection with <input> bookmarks. With INPUT not inline, the
// first and last selected lines counted as containers, so making a list, quote
// or indent from a selection skipped them. fastmail's Squire has INPUT and
// IFRAME inline. (SnappyMail 773445eaf)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const read = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const dist = read('vendors/squire2/dist/squire-raw.js');
const patch = read('vendors/squire2/tachyon.patch');

test('the built editor treats INPUT and IFRAME as inline', () => {
	const line = dist.match(/var inlineNodeNames = (\/.*\/);/);
	assert.ok(line, 'no inlineNodeNames in squire-raw.js');
	const inline = new Function('return ' + line[1])();
	for (const name of ['INPUT', 'IFRAME', 'IMG', 'INS', 'SPAN', '#text']) {
		assert.ok(inline.test(name), name + ' is not inline');
	}
	for (const name of ['DIV', 'P', 'LI', 'BLOCKQUOTE', 'I']) {
		assert.strictEqual(inline.test(name), 'I' === name, name);
	}
});

test('tachyon.patch carries the change, so a rebuild keeps it', () => {
	assert.match(patch, /diff --git a\/source\/node\/Category\.ts b\/source\/node\/Category\.ts/);
	assert.match(patch, /\n\+.*I\(\?:FRAME\|MG\|NPUT\|NS\)\?/);
});
