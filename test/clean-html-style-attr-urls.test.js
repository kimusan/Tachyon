'use strict';
// Run with: node --test test/clean-html-style-attr-urls.test.js
//
// In a style attribute, background-image, list-style-image and content go
// through the remote content consent: a remote url() is held back until the
// user shows images. Only the first url() of the value was looked at, and one
// with an inline data:image/ put the whole value back, so the remote layers or
// image-set() candidates after it loaded without asking. On an image hidden as
// a tracking pixel, those three properties skipped the check altogether.
//
// There is no DOM in node, so the statements are sliced out of Html.js and run
// against a stand-in style, holding values as the browser serializes them.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const html = fs.readFileSync(path.join(__dirname, '..', 'dev/Common/Html.js'), 'utf8');
const start = html.indexOf('\t\t\t// Only the three properties below');
const end = html.indexOf("//\t\t\t\toStyle.removeProperty('background-image');", start);
const loads = html.match(/^\tcssLoads = [\s\S]*?,$/m);
const pending = html.match(/^\tcssPending = .*,$/m);

const kebab = name => name.replace(/[A-Z]/g, c => '-' + c.toLowerCase());
const style = declarations => {
	const map = new Map(Object.entries(declarations));
	return new Proxy({}, {
		get: (t, k) => {
			if ('length' === k) return map.size;
			if (/^\d+$/.test(k)) return [...map.keys()][k];
			if ('getPropertyValue' === k) return name => map.get(name) || '';
			if ('removeProperty' === k) return name => map.delete(name);
			if ('string' === typeof k) return map.get(kebab(k)) || '';
		},
		set: (t, k, v) => (null == v || '' === v ? map.delete(kebab(k)) : map.set(kebab(k), v), true)
	});
};

const clean = (declarations, skipStyle = false) => {
	const oStyle = style(declarations), result = {};
	const urls = start === -1 || end === -1 || !loads || !pending ? null : new Function(
		'oStyle', 'skipStyle', 'result', 'name', 'findAttachmentByCid', 'SettingsUserStore',
		`const httpre = /^(https?:)?\\/\\//i, ${loads[0].trim().replace(/,$/, ';')}`
		+ ` const ${pending[0].trim().replace(/,$/, ';')}`
		+ html.slice(start, end) + ' return { urls_remote, urls_broken }; } return {};'
	)(oStyle, skipStyle, result, 'IMG', () => null, {});
	assert.ok(urls, 'no style attribute handling found in dev/Common/Html.js');
	const kept = {};
	for (let i = 0; i < oStyle.length; ++i) kept[oStyle[i]] = oStyle.getPropertyValue(oStyle[i]);
	return { kept, remote: urls.urls_remote || [], externals: !!result.hasExternals };
};

test('every remote layer waits for consent', () => {
	for (const value of [
		'url("data:image/gif,x"), url("https://t.example/e.png")',
		'image-set(url("data:image/gif,x") 1x, url("https://t.example/b.png") 2x)',
		'url("data:image/gif,x"), url("?/ProxyExternal/aHR0cHM6Ly90LmV4YW1wbGU")'
	]) {
		const r = clean({ 'background-image': value, color: 'red' });
		assert.deepStrictEqual(r.kept, { color: 'red' }, `kept: ${value}`);
	}
	const r = clean({ 'list-style-image': 'url("data:image/gif,x"), url("https://t.example/e.png")' });
	assert.deepStrictEqual(r.remote, [['listStyleImage', 'https://t.example/e.png']]);
	assert.ok(r.externals);
});

test('inline images stay', () => {
	for (const value of ['url("data:image/gif,x")', 'url("data:image/gif,x"), url("data:image/png;base64,AAAA")']) {
		assert.deepStrictEqual(clean({ 'background-image': value }).kept, { 'background-image': value });
	}
});

test('a hidden tracking pixel keeps no url()', () => {
	const r = clean({ 'background-image': 'url("https://t.example/p.gif")', display: 'none' }, true);
	assert.deepStrictEqual(r.kept, { display: 'none' });
});

// A var() fallback is never checked: the longhands of a shorthand that uses
// one read "" in the browser, while cssText writes out the whole shorthand
test('a var() fallback does not get past the check', () => {
	for (const skipStyle of [false, true]) {
		const r = clean({ 'background-image': '', 'background-color': '', 'border-color': 'var(--b, red)', color: 'green' },
			skipStyle);
		assert.deepStrictEqual(r.kept, { color: 'green' });
		assert.deepStrictEqual(r.remote, []);
	}
});
