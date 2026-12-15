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
		['push', 'unshift', 'remove', 'forEach', 'find', 'map', 'filter', 'includes'].forEach(m =>
			obs[m] = (...args) => Array.prototype[m].apply(obs(), args));
		return obs;
	},
	computed: fn => fn,
	isObservable: v => !!v?.isObs,
	isObservableArray: v => !!v?.isArr
};
global.rl = { i18n: (key, params) => key + (params ? JSON.stringify(params) : ''), app: { Remote: {} } };
let ids = 0;
global.Jua = { randomId: () => 'id' + ++ids };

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

// Roundcube writes plain Sieve with "# rule:[name]" comments, no filter data
const roundcube = [
	'require "copy";',
	'require "mailbox";',
	'require "imap4flags";',
	'require ["fileinto"];',
	'# rule:[Facebook]',
	'if anyof (header :contains "from" "facebook.com", header :contains "from" "facebookmail.com")',
	'{',
	'    fileinto "Facebook";',
	'    stop;',
	'}',
	'# rule:[Nyhedsbreve]',
	'if anyof (header :contains "from" "idg.dk", header :contains "from" "version2.dk")',
	'{',
	'    fileinto "nyhedsbreve";',
	'    stop;',
	'}',
	''
].join('\n');

test('a Roundcube script converts rule by rule', async () => {
	const { sieveScriptToFilters } = await load();
	const { filters, lost } = sieveScriptToFilters(roundcube);
	assert.deepStrictEqual(lost, []);
	assert.deepStrictEqual(filters.map(f => f.name()), ['Facebook', 'Nyhedsbreve']);
	const json = JSON.parse(JSON.stringify(filters[0]));
	assert.strictEqual(json.ConditionsType, 'Any');
	assert.deepStrictEqual(json.Conditions.map(c => [c.Field, c.Type, c.Value]),
		[['From', 'Contains', 'facebook.com'], ['From', 'Contains', 'facebookmail.com']]);
	assert.strictEqual(json.ActionType, 'MoveTo');
	assert.strictEqual(json.ActionValue, 'Facebook');
	assert.strictEqual(json.Stop, true);
	assert.strictEqual(json.MarkAsRead, false);
});

test('the simple editor writes the same rules back', async () => {
	const { sieveScriptToFilters, filtersToSieveScript } = await load();
	const generated = filtersToSieveScript(sieveScriptToFilters(roundcube).filters);
	// Parse the generated code, not the filter data in its comments
	const code = generated.replace(/\/\*[\s\S]*?\*\//g, '');
	const { filters, lost } = sieveScriptToFilters(code);
	assert.deepStrictEqual(lost, []);
	assert.deepStrictEqual(
		filters.map(f => { const j = JSON.parse(JSON.stringify(f)); delete j.ID; delete j.Name; return j; }),
		sieveScriptToFilters(roundcube).filters.map(f => {
			const j = JSON.parse(JSON.stringify(f)); delete j.ID; delete j.Name; return j;
		})
	);
});

test('the actions and tests of the simple editor are read', async () => {
	const { sieveScriptToFilters } = await load();
	const { filters, lost } = sieveScriptToFilters([
		'require ["fileinto", "imap4flags", "body", "vacation", "reject", "regex"];',
		'if allof (header :is ["To", "Cc"] ["a@example.com", "b@example.com"], not header :contains "Subject" "x",',
		'  header :regex "X-Spam" "^yes", size :over 100K) { addflag "\\\\Seen"; fileinto "INBOX"; redirect "c@example.com"; }',
		'if body :text :contains "unsubscribe" { discard; stop; }',
		'if true { vacation :days 3 :subject "Away" :addresses ["me@example.com"] "Back soon"; }',
		'if header :contains "List-Id" "x" { reject "No"; }'
	].join('\r\n'));
	assert.deepStrictEqual(lost, []);
	const json = filters.map(f => JSON.parse(JSON.stringify(f)));
	assert.strictEqual(json[0].ConditionsType, 'All');
	assert.deepStrictEqual(json[0].Conditions.map(c => [c.Field, c.Type, c.Value, c.ValueSecond]), [
		['Recipient', 'EqualTo', 'a@example.com,b@example.com', ''],
		['Subject', 'NotContains', 'x', ''],
		['Header', 'Regex', '^yes', 'X-Spam'],
		['Size', 'Over', '100K', '']
	]);
	assert.deepStrictEqual([json[0].ActionType, json[0].ActionValue, json[0].Keep, json[0].MarkAsRead, json[0].Stop],
		['Forward', 'c@example.com', true, true, false]);
	assert.deepStrictEqual([json[1].Conditions[0].Field, json[1].Conditions[0].Type, json[1].ActionType, json[1].Stop],
		['Body', 'Text', 'Discard', true]);
	assert.deepStrictEqual([json[2].Conditions.length, json[2].ActionType, json[2].ActionValue,
		json[2].ActionValueSecond, json[2].ActionValueThird, json[2].ActionValueFourth],
		[0, 'Vacation', 'Back soon', 'Away', '3', 'me@example.com']);
	assert.deepStrictEqual([json[3].ActionType, json[3].ActionValue], ['Reject', 'No']);
});

test('rules the simple editor cannot show are named as lost', async () => {
	const { sieveScriptToFilters } = await load();
	const { filters, lost } = sieveScriptToFilters([
		'require ["fileinto", "copy"];',
		'# rule:[Copy]',
		'if header :contains "from" "a" { fileinto :copy "A"; }',
		'# rule:[Wildcard]',
		'if header :matches "subject" "*sale*" { discard; }',
		'# rule:[Nested]',
		'if allof (anyof (header :contains "from" "a", header :contains "from" "b"), size :under 1K) { discard; }',
		'# rule:[Two folders]',
		'if header :contains "from" "c" { fileinto "C"; fileinto "D"; }',
		'if header :contains "from" "d" { discard; }',
		'elsif header :contains "from" "e" { discard; }',
		'else { keep; }',
		'# rule:[Plain]',
		'if header :contains "from" "f" { fileinto "F"; stop; }',
		'elsif header :contains "from" "g" { fileinto "G"; }'
	].join('\r\n'));
	assert.deepStrictEqual(lost, ['Copy', 'Wildcard', 'Nested', 'Two folders',
		'POPUPS_SIEVE_SCRIPT/CONVERT_RULE{"N":2}', 'POPUPS_SIEVE_SCRIPT/CONVERT_RULE{"N":3}']);
	// An elsif after a rule that stops runs like an if
	assert.deepStrictEqual(filters.map(f => f.actionValue()), ['', 'F', 'G']);
});
