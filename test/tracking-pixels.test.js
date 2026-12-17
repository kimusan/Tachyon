'use strict';
// Run with: node --test test/tracking-pixels.test.js
//
// An image is hidden as a tracking pixel when it is tiny, invisible or comes
// from a known open-tracking address. The address list only had four entries,
// so the open pixels of SendGrid, Amazon SES, HubSpot and the like loaded as
// soon as "Show images" was clicked or the sender was whitelisted. The list is
// kept to open-tracking paths: a whole host would hide real newsletter images.
//
// There is no DOM in node, so the list is sliced out of Html.js.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const html = fs.readFileSync(path.join(__dirname, '..', 'dev/Common/Html.js'), 'utf8');
const list = html.match(/^\topenTrackers = (\[[\s\S]*?^\t\]),$/m);
const openTrackers = list && new Function('return ' + list[1])();
const isTracker = url => openTrackers.some(re => re.test(url));

test('known open-tracking addresses are hidden', () => {
	assert.ok(openTrackers, 'no openTrackers list in dev/Common/Html.js');
	for (const url of [
		'https://u1234.ct.sendgrid.net/wf/open?upn=abc123',
		'https://example.us1.list-manage.com/track/open.php?u=1&id=2',
		'https://mandrillapp.com/track/open.php?u=1',
		'https://abc.r.eu-west-1.awstrack.me/I0/0102018c0f3a1b2c-1a2b3c4d-5e6f-4a5b-8c9d-0e1f2a3b4c5d-000000/x',
		'https://x.mjt.lu/oo/AbCdEf.gif',
		'https://pstmrk.it/open?m=abc',
		'https://r20.rs6.net/on.jsp?a=1&r=3',
		'https://t.hubspotemail.net/e2t/to/abc',
		'https://d2v8tf04.na1.hubspotlinks.com/e2t/o/abc',
		'https://open.convertkit-mail2.com/o/abc',
		'https://example.activehosted.com/lt.php?nl=1&c=2&m=3&s=4&l=open',
		'https://openrate.aweber.com/y/o/?l=abc',
		'https://click.example.com/open.aspx?ffcb10-fe',
		'https://example.myshopify.com/tools/emails/open/abc',
		'https://github.com/notifications/beacon/abc.gif'
	]) {
		assert.ok(isTracker(url), url);
	}
});

test('ordinary newsletter images are not', () => {
	for (const url of [
		'https://mcusercontent.com/abc/images/logo.png',
		'https://img.mjt.lu/tplimg/abc/b/x.png',
		'https://cdn.shopify.com/s/files/1/abc/banner.jpg',
		'https://example.com/images/open-house.jpg',
		'https://hs-12345.f.hubspotemail.net/hub/12345/hubfs/logo.png',
		'https://example.com/opening-hours/track.png'
	]) {
		assert.ok(!isTracker(url), url);
	}
});

test('a hidden pixel is counted for the message view', () => {
	assert.match(html, /trackingPixels: 0,/);
	assert.match(html, /\+\+result\.trackingPixels;\n\t+\}/, 'a pixel hidden by size or address is not counted');
	assert.match(html, /'IMG' === name && httpre\.test\(.*\) && \+\+result\.trackingPixels;\n\t+oElement\.remove\(\);/,
		'a hidden remote image is removed but not counted');
	const model = fs.readFileSync(path.join(__dirname, '..', 'dev/Model/Message.js'), 'utf8');
	assert.match(model, /this\.trackingPixels\(result\.trackingPixels\);/);
	const view = fs.readFileSync(path.join(__dirname, '..',
		'tachyon/v/0.0.0/app/templates/Views/User/MailMessageView.html'), 'utf8');
	assert.match(view, /visible: message\(\)\.trackingPixels\(\)/);
});

// A pixel sized in a <style> block, `.px{width:1px;height:1px}`, was not seen:
// the check only read the image's own style. The rules are read before the
// element walk renames or drops the classes they match on, and whether styles
// are allowed or not. Checked in a browser, as node has no CSS parser:
// .px{width:1px}, td.spacer img{max-height:0} and .fade{opacity:0} match;
// width:120px, width:100% and sizes inside @media do not.
test('images sized into pixels by a <style> block are hidden', () => {
	assert.match(html, /^\tcssPixelImages = root => \{/m, 'no cssPixelImages() in dev/Common/Html.js');
	const walk = html.indexOf("[...tmpl.content.querySelectorAll('*')].forEach(oElement =>");
	const scan = html.indexOf('const cssPixelImgs = cssPixelImages(tmpl.content);');
	const strip = html.indexOf("':not('+allowedTags+'),a:empty,span:empty'");
	assert.ok(-1 < scan && scan < strip && scan < walk,
		'the <style> rules are read after tags or classes are already gone');
	assert.match(html, /openTrackers\.some\(re => re\.test\(value\)\)\n\t+\|\| cssPixelImgs\.has\(oElement\)/);
	// Not tied to allowStyles(), which only decides whether the block is kept
	assert.doesNotMatch(html.slice(html.indexOf('cssPixelImages = root =>'), html.indexOf('return images;')),
		/allowStyles/);
});
