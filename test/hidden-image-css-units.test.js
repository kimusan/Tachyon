'use strict';
// Run with: node --test test/hidden-image-css-units.test.js
//
// "Detect hidden images" hides an image whose width is under 2px or whose
// max-width or max-height is under 3px. The size went through pInt(), so
// max-width:2in or width:1.5em counted as 2 and 1 pixels and real images were
// hidden as tracking pixels. (SnappyMail #1963: a12f6bb02, 70d015970, 814df9892;
// their unit table is wrong for mm, pt and vw, so this one is written anew.)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const src = fs.readFileSync(path.join(__dirname, '..', 'dev/Common/Html.js'), 'utf8');
const helper = src.match(/^\tcssPixels = value => \{[\s\S]*?^\t\},$/m);
const cssPixels = helper && new Function('const ' + helper[0].trim().replace(/,$/, ';') + ' return cssPixels;')();

test('the hidden-image check converts the sizes to pixels', () => {
	assert.ok(helper, 'no cssPixels() in dev/Common/Html.js');
	assert.match(src, /3 > cssPixels\(oStyle\.maxHeight\)/);
	assert.match(src, /3 > cssPixels\(oStyle\.maxWidth\)/);
	assert.match(src, /2 > cssPixels\(oStyle\.width\)/);
	assert.doesNotMatch(src, /> pInt\(oStyle\.(maxHeight|maxWidth|width)\)/);
});

test('tracking-pixel sizes stay small', () => {
	for (const [value, px] of [['1px', 1], ['1', 1], ['0', 0], ['0%', 0], ['0.5pt', 2 / 3], ['0.01in', 0.96]]) {
		assert.ok(Math.abs(cssPixels(value) - px) < 1e-9, `${value}: ${cssPixels(value)}`);
	}
});

test('real sizes in other units are not', () => {
	for (const [value, px] of [['2in', 192], ['1.5em', 24], ['2rem', 32], ['1cm', 96 / 2.54], ['10mm', 960 / 25.4],
		['12pt', 16], ['1pc', 16], ['1vw', 3.2], ['2 px', 2], ['.5in', 48]]) {
		assert.ok(Math.abs(cssPixels(value) - px) < 1e-9, `${value}: ${cssPixels(value)}`);
	}
	for (const value of ['50%', 'auto', 'none', 'calc(100% - 2px)', '', '3furlongs']) {
		assert.strictEqual(cssPixels(value), Infinity, value);
	}
});
