'use strict';
// Run with: node --test test/message-popup-attachment-escape.test.js
//
// Opening a message in a new window, or printing it, writes it into a popup
// on this origin. The attachment names went in as HTML, and a part of a
// message parsed in the browser (an attached message, PGP/MIME or S/MIME)
// keeps the file name its sender wrote, < and > included: a
// <meta http-equiv=refresh> there sent the popup, which keeps window.opener,
// to the sender's page.
//
// The real statement and the real encodeHtml are sliced out of the sources.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const read = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const htmlSrc = read('dev/Common/Html.js'), messageSrc = read('dev/Model/Message.js');

const line = messageSrc.split('\n').find(l => l.includes('attachments += `<a href='));
const encode = 'const ' + htmlSrc.match(/^\thtmlre = .*,$/m)[0].trim() + ' '
	+ htmlSrc.match(/^\thtmlmap = \{[\s\S]*?^\t\},$/m)[0].trim() + ' '
	+ htmlSrc.split('\n').find(l => l.includes('encodeHtml = text =>')).trim().replace(/,$/, ';');

test('attachment names and links are escaped in the popup', () => {
	assert.ok(line, 'no attachment line in popupMessage()');
	const out = new Function('attachment', `${encode} let attachments = ''; ${line} return attachments;`)({
		fileName: '<meta http-equiv=refresh content=0,url=https://evil.example/>',
		linkDownload: () => 'data:text/html;"><img src=x>'
	});
	assert.ok(!/<meta|<img/.test(out), out);
	assert.match(out, /&lt;meta http-equiv=refresh/);
});
