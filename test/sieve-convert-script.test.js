'use strict';
// Run with: node --test test/sieve-convert-script.test.js
//
// Text typed into the simple script's Sieve view was thrown away on save,
// because the simple script is always rebuilt from its filters (#259). The
// popup now converts between the simple and an advanced script instead, and
// warns before converting to simple when anything would be lost. That warning
// rests on one thing: a script the simple editor wrote comes back unchanged
// when its filters are read back and written again, apart from the comment
// header naming the app, and a hand-written rule does not.
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { rollup } = require('rollup');

const dev = path.join(__dirname, '..', 'dev');

// Just enough knockout for the sieve models
const observable = value => {
	const subs = [];
	const obs = function (v) {
		if (!arguments.length) return value;
		value = v;
		subs.forEach(fn => fn(v));
	};
	obs.subscribe = fn => (subs.push(fn), { dispose() {} });
	obs.isObs = true;
	return obs;
};
global.ko = {
	observable,
	observableArray: value => {
		const obs = observable(value || []);
		obs.isArr = true;
		['push', 'unshift', 'remove', 'forEach', 'find', 'map', 'filter'].forEach(m =>
			obs[m] = (...args) => Array.prototype[m].apply(obs(), args));
		return obs;
	},
	computed: fn => fn,
	isObservable: v => !!v?.isObs,
	isObservableArray: v => !!v?.isArr
};
global.rl = { i18n: key => key, app: { Remote: {} } };

async function load() {
	const bundle = await rollup({
		input: path.join(dev, 'Sieve/Model/Script.js'),
		plugins: [{
			name: 'dev-paths',
			resolveId: id => /^[A-Z]\w*\//.test(id) ? path.join(dev, id + '.js') : null
		}],
		onwarn: () => {}
	});
	const { output } = await bundle.generate({ format: 'cjs', exports: 'named' });
	const module = { exports: {} };
	new Function('module', 'exports', 'require', output[0].code)(module, module.exports, require);
	return module.exports;
}

// The same comparison as in dev/Sieve/View/Script.js
const sieveCode = body => body.replace(/^\s*#.*$/gm, '').replace(/\s+/g, ' ').trim();

const filterJson = (id, name, folder) => ({
	'@Object': 'Object/Filter',
	ID: id, Enabled: true, Name: name, Conditions: [
		{ '@Object': 'Object/FilterCondition', Field: 'From', Type: 'Contains', Value: 'news@example.com' }
	],
	ConditionsType: 'Any', ActionType: 'MoveTo', ActionValue: folder, Stop: true
});

test('a script the simple editor wrote converts without loss', async () => {
	const { SieveScriptModel, filtersToSieveScript, rainloopScriptToFilters } = await load();
	// Build the filters the way a load does, from a generated script
	const seed = SieveScriptModel.reviveFromJson({
		'@Object': 'Object/SieveScript', name: 'rainloop.user', active: true,
		body: [
			'# RAINLOOP:SIEVE', '/*', 'BEGIN:FILTER:a1', 'BEGIN:HEADER',
			Buffer.from(JSON.stringify(filterJson('a1', 'News', 'INBOX/News'))).toString('base64'),
			'END:HEADER', '*/', '/* END:FILTER */'
		].join('\r\n')
	});
	assert.ok(seed, 'the seed script did not load');
	assert.strictEqual(seed.filters().length, 1, 'the filter data was not read');

	const generated = seed.filtersToRaw();
	assert.match(generated, /fileinto "INBOX\/News"/, 'the filter wrote no Sieve code');
	// What another app's simple editor wrote has a different header line
	const fromElsewhere = generated.replace('This is Tachyon sieve script.', 'This is SnappyMail sieve script.');
	const back = rainloopScriptToFilters(fromElsewhere);
	assert.strictEqual(back.length, 1);
	assert.strictEqual(sieveCode(filtersToSieveScript(back)), sieveCode(fromElsewhere),
		'a generated script no longer survives a round trip, so converting it to '
		+ 'simple would always warn that something is lost');
});

test('a hand-written rule is detected as lost', async () => {
	const { SieveScriptModel, filtersToSieveScript, rainloopScriptToFilters } = await load();
	const seed = SieveScriptModel.reviveFromJson({
		'@Object': 'Object/SieveScript', name: 'rainloop.user', active: true,
		body: [
			'# RAINLOOP:SIEVE', '/*', 'BEGIN:FILTER:a1', 'BEGIN:HEADER',
			Buffer.from(JSON.stringify(filterJson('a1', 'News', 'INBOX/News'))).toString('base64'),
			'END:HEADER', '*/', '/* END:FILTER */'
		].join('\r\n')
	});
	const edited = seed.filtersToRaw() + '\r\nif header :contains "subject" "x" { discard; }\r\n';
	const back = rainloopScriptToFilters(edited);
	assert.strictEqual(back.length, 1, 'the filter itself should still be read');
	assert.notStrictEqual(sieveCode(filtersToSieveScript(back)), sieveCode(edited),
		'a rule added by hand is not noticed, so converting to simple would drop it without a warning');
});

test('a script with no filter data yields no filters', async () => {
	const { rainloopScriptToFilters } = await load();
	assert.strictEqual(rainloopScriptToFilters('require "fileinto";\r\nif true { keep; }').length, 0);
});
