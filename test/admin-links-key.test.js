'use strict';
// Run with: node --test test/admin-links-key.test.js
//
// The admin client built its request URLs from Admin.path, which the server
// sent to anyone in /?/AdminAppData: the admin_panel.key an operator set to
// hide the admin panel. The client now takes the key from the address the
// panel was opened with.
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { rollup } = require('rollup');

const dev = path.join(__dirname, '..', 'dev');

async function links(search) {
	const stand = {
		'Common/Utils': 'export const pInt = v => parseInt(v, 10) || 0;',
		'Common/Globals': `export const doc = { location: { pathname: '/mail/', search: ${JSON.stringify(search)} } },
			Settings = { app: () => '' }, SettingsAdmin = () => undefined;`
	};
	const bundle = await rollup({
		input: path.join(dev, 'Common/Links.js'),
		plugins: [{
			name: 'stand-ins',
			resolveId: id => id in stand ? '\0' + id : null,
			load: id => id.startsWith('\0') ? stand[id.slice(1)] : null
		}],
		onwarn: () => {}
	});
	const { output } = await bundle.generate({ format: 'cjs', exports: 'named' });
	const module = { exports: {} };
	globalThis.rl = { adminArea: () => true };
	new Function('module', 'exports', output[0].code)(module, module.exports);
	return module.exports;
}

test('admin requests go to the key the panel was opened with', async () => {
	assert.strictEqual((await links('?hidden-key')).serverRequest('Json'), '/mail/?hidden-key/Json/&q[]=/0/');
});
