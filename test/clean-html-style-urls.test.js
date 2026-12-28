'use strict';
// Run with: node --test test/clean-html-style-urls.test.js
//
// With "allow styles" on, a message's <style> blocks are kept, inside the
// message's namespace and without declarations that load something (they would
// skip the remote content consent). Our own regex parser read some blocks
// differently than the browser: a "{" in a rule body or a "}" in a string let
// a rule out of the namespace, over the whole webmail UI, or a url() past the
// filter; an unclosed url( or a second image-set() candidate went past it too.
// The browser parses the block now (CSSStyleSheet), and only what it parsed is
// written out.
//
// There is no DOM in node, so the helpers are sliced out of Html.js and run on
// stand-ins of the CSS object model, holding what Chromium and Firefox make of
// the blocks.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const html = fs.readFileSync(path.join(__dirname, '..', 'dev/Common/Html.js'), 'utf8');
const start = html.indexOf('\tcssLoads = ');
const end = html.indexOf('\t/**\n\t * The images a <style>', start);

class CSSStyleRule {
	constructor(selectorText, declarations, cssRules = []) {
		this.selectorText = selectorText;
		this.cssRules = cssRules;
		const list = declarations.slice();
		this.style = new Proxy({
			get length() { return list.length; },
			getPropertyValue: name => (list.find(d => d[0] === name) || [, ''])[1],
			// A shorthand goes with its longhands
			removeProperty: name => {
				const names = { 'white-space': ['white-space-collapse', 'text-wrap-mode'] }[name] || [name];
				for (let i = list.length; i--;) names.includes(list[i][0]) && list.splice(i, 1);
			},
			get cssText() { return list.map(d => `${d[0]}: ${d[1]};`).join(' '); }
		}, { get: (t, k) => /^\d+$/.test(k) ? list[k][0] : t[k] });
	}
}
class CSSMediaRule {
	constructor(mediaText, cssRules) {
		this.media = { mediaText };
		this.cssRules = cssRules;
	}
}
class CSSFontFaceRule {}

const ordinary = 'body{margin:0} html .x, p.y > a:is(b, c)[title="a,b"]{color:red;-webkit-text-size-adjust:100%;'
	+ 'white-space:nowrap;background:url(data:image/png;base64,AAAA) no-repeat}'
	+ ' @media screen{.x{width:100%!important}} @font-face{font-family:x;src:url(https://t.example/j)}';

// What the browsers make of each block
const parsed = {
	// F37: "x{}" is a nested rule, so "#rl-app::after" is a rule of its own
	"a{x{}}#rl-app::after{content:'X';position:fixed}": () => [
		new CSSStyleRule('a', [], [new CSSStyleRule('& x', [])]),
		new CSSStyleRule('#rl-app::after', [['content', '"X"'], ['position', 'fixed']])
	],
	// F82: the "}" is part of the string
	"p{content:'} ;background:url(https://t%2Eexample/o);{}": () => [
		new CSSStyleRule('p', [['content', '"} ;background:url(https://t%2Eexample/o);{}"']])
	],
	// F77: an unclosed url( is a URL all the same
	'div{color:red;background:url(https://t.example/g/': () => [
		new CSSStyleRule('div', [['color', 'red'], ['background-image', 'url("https://t.example/g/")'],
			['background-color', 'initial']])
	],
	// F54: image-set() strings are url() by now
	".a{background:image-set(url(data:image/gif,x) 1x, 'https://t.example/b.png' 2x)}": () => [
		new CSSStyleRule('.a', [
			['background-image', 'image-set(url("data:image/gif,x") 1x, url("https://t.example/b.png") 2x)']])
	],
	// The longhands of a shorthand with a var() read "", the cssText of the
	// browser writes the shorthand out, fallback url() and all
	'.v{background:var(--n, url(https://t.example/v.png)) red;color:blue} .w{margin:var(--m, 4px)}': () => [
		new CSSStyleRule('.v', [['color', 'blue'], ['background-image', ''], ['background-color', '']]),
		new CSSStyleRule('.w', [['margin-top', ''], ['margin-right', ''], ['margin-bottom', ''], ['margin-left', '']])
	],
	// Escapes are resolved in cssText and selectorText
	['.x{content:"\\3c/style\\3e\\3cimg src=x\\3e"} a[title="\\3c/STYLE\\3e"]{color:red}'
		+ ' @media (width < 600px){.y{color:blue}}']: () => [
		new CSSStyleRule('.x', [['content', '"</style><img src=x>"']]),
		new CSSStyleRule('a[title="</STYLE>"]', [['color', 'red']]),
		new CSSMediaRule('(width < 600px)', [new CSSStyleRule('.y', [['color', 'blue']])])
	],
	[ordinary]: () => [
		new CSSStyleRule('body', [['margin', '0px']]),
		new CSSStyleRule('html .x, p.y > a:is(b, c)[title="a,b"]', [['color', 'red'],
			['-webkit-text-size-adjust', '100%'], ['white-space-collapse', 'collapse'], ['text-wrap-mode', 'nowrap'],
			['background-image', 'url("data:image/png;base64,AAAA")'], ['background-repeat', 'no-repeat']]),
		new CSSMediaRule('screen', [new CSSStyleRule('.x', [['width', '100% !important']])]),
		new CSSFontFaceRule()
	]
};
class CSSStyleSheet {
	replaceSync(text) {
		assert.ok(parsed[text], `no stand-in for ${text}`);
		this.cssRules = parsed[text]();
	}
}

const helpers = parse => start === -1 || end === -1 ? null : new Function(
	'CSSStyleSheet', 'CSSStyleRule', 'CSSMediaRule', 'cssParses',
	`const ${html.slice(start, end).trim().replace(/,$/, ';')} return { cssLoads, cssSelectors, parseCSS };`
)(CSSStyleSheet, CSSStyleRule, CSSMediaRule, parse);
const h = helpers(true);
const out = source => {
	const css = h.parseCSS(source);
	css.applyNamespace('#ns');
	return css.toString();
};

test('the browser parses <style> blocks', () => {
	assert.ok(h, 'no cssLoads() ... parseCSS() in dev/Common/Html.js');
	assert.match(html, /allowStyles\(\) && cssParses\)/, 'styles are allowed without CSSStyleSheet');
	assert.strictEqual(helpers(false).parseCSS('a{color:red}').length, 0, 'parsed without CSSStyleSheet');
});

test('every rule stays inside the namespace', () => {
	const css = out("a{x{}}#rl-app::after{content:'X';position:fixed}");
	assert.strictEqual(css, '#ns .mail-body #rl-app::after {\ncontent: "X"; position: fixed;}\n');
});

test('declarations that load something are dropped', () => {
	assert.strictEqual(out("p{content:'} ;background:url(https://t%2Eexample/o);{}"), '');
	assert.strictEqual(out('div{color:red;background:url(https://t.example/g/'),
		'#ns .mail-body div {\ncolor: red; background-color: initial;}\n');
	assert.strictEqual(out(".a{background:image-set(url(data:image/gif,x) 1x, 'https://t.example/b.png' 2x)}"), '');
	for (const value of [
		'url("https://t.example/p.gif")',
		'url("?/ProxyExternal/aHR0cHM6Ly9ldmls")',
		'url("data:image/gif,x"), url("https://t.example/e.png")',
		'image-set(url("https://t.example/a.png") 1x)',
		'-webkit-cross-fade(url("data:image/gif,x"), url("https://t.example/c.png"), 50%)',
		'image("https://t.example/d.png")',
		'element(#x)',
		'url("https://t.example/c"), auto'
	]) {
		assert.ok(h.cssLoads(value), `kept: ${value}`);
	}
});

test('inline images and ordinary declarations stay', () => {
	for (const value of ['red', '"\\2022"', 'url("data:image/png;base64,AAAA") no-repeat',
		'image-set(url("data:image/gif,x") 1x)']) {
		assert.ok(!h.cssLoads(value), `dropped: ${value}`);
	}
	assert.strictEqual(out(ordinary),
		'#ns .mail-body {\nmargin: 0px;}\n'
		+ '#ns .mail-body .msg-x,#ns .mail-body p.msg-y > a:is(b, c)[title="a,b"] {\n'
		+ 'color: red; background-image: url("data:image/png;base64,AAAA"); background-repeat: no-repeat;}\n'
		+ '@media screen {\n#ns .mail-body .msg-x {\nwidth: 100% !important;}\n}\n');
});

test('selector lists split at their own commas only', () => {
	assert.deepStrictEqual(h.cssSelectors('a, b:is(c, d) > e[title="f,g"], h[title=\'i)\'], j\\,k'),
		['a', 'b:is(c, d) > e[title="f,g"]', "h[title='i)']", 'j\\,k']);
});

test('declarations with a var() are dropped', () => {
	assert.strictEqual(out('.v{background:var(--n, url(https://t.example/v.png)) red;color:blue} .w{margin:var(--m, 4px)}'),
		'#ns .mail-body .msg-v {\ncolor: blue;}\n');
});

// The <style> element is serialized raw and parsed again
test('no "</" gets out of the style block', () => {
	const css = out('.x{content:"\\3c/style\\3e\\3cimg src=x\\3e"} a[title="\\3c/STYLE\\3e"]{color:red}'
		+ ' @media (width < 600px){.y{color:blue}}');
	assert.ok(!css.includes('</'), css);
	assert.ok(css.includes('content: "<\\/style><img src=x>";'), css);
	assert.ok(css.includes('a[title="<\\/STYLE>"]'), css);
	assert.ok(css.includes('@media (width < 600px)'), 'a media range query lost its "<"');
});
