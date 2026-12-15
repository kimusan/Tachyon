import { AbstractModel } from 'Sieve/Model/Abstract';
import { FilterModel } from 'Sieve/Model/Filter';
import { i18n, koArrayWithDestroy } from 'Sieve/Utils';
import { parseScript } from 'Sieve/Parser';
import { GrammarCommand, GrammarComment, GrammarHashComment } from 'Sieve/Grammar';
import { DiscardCommand, FileIntoCommand, KeepCommand, RedirectCommand } from 'Sieve/Commands/Actions';
import { ElsIfCommand, IfCommand, RequireCommand, StopCommand } from 'Sieve/Commands/Controls';
import { AddressTest, AllOfTest, AnyOfTest, HeaderTest, NotTest, SizeTest, TrueTest } from 'Sieve/Commands/Tests';
import { BodyTest } from 'Sieve/Extensions/rfc5173';
import { VacationCommand } from 'Sieve/Extensions/rfc5230';
import { AddFlagCommand } from 'Sieve/Extensions/rfc5232';
import { RejectCommand } from 'Sieve/Extensions/rfc5429';

export const SIEVE_FILE_NAME = 'rainloop.user';

// collectionToFileString
export function filtersToSieveScript(filters)
{
	let eol = '\r\n',
		split = /.{0,74}/g,
		require = {},
		parts = [
			'# This is Tachyon sieve script.',
			'# Please don\'t change anything here.',
			'# RAINLOOP:SIEVE',
			''
		];

	const quote = string => '"' + string.replace(/(\\|")/g, '\\$1') + '"';
	const StripSpaces = string => string.replace(/\s+/, ' ');

	// conditionToSieveScript
	const conditionToString = (condition, require) =>
	{
		let result = '',
			type = condition.type(),
			field = condition.field(),
			value = condition.value(),
			valueSecond = condition.valueSecond();

		if (value.length && ('Header' !== field || valueSecond.length)) {
			switch (type)
			{
				case 'NotEqualTo':
					result += 'not ';
					type = ':is';
					break;
				case 'EqualTo':
					type = ':is';
					break;
				case 'NotContains':
					result += 'not ';
					type = ':contains';
					break;
				case 'Text':
				case 'Raw':
				case 'Over':
				case 'Under':
				case 'Contains':
					type = ':' + type.toLowerCase();
					break;
				case 'Regex':
					type = ':regex';
					require.regex = 1;
					break;
				default:
					return '/* @Error: unknown type value ' + type + '*/ false';
			}

			switch (field)
			{
				case 'From':
					result += 'header ' + type + ' ["From"]';
					break;
				case 'Recipient':
					result += 'header ' + type + ' ["To", "CC"]';
					break;
				case 'Subject':
					result += 'header ' + type + ' ["Subject"]';
					break;
				case 'Header':
					result += 'header ' + type + ' [' + quote(valueSecond) + ']';
					break;
				case 'Body':
					// :text :raw :content
					result += 'body ' + type + ' :contains';
					require.body = 1;
					break;
				case 'Size':
					result += 'size ' + type;
					break;
				default:
					return '/* @Error: unknown field value ' + field + ' */ false';
			}

			if (('From' === field || 'Recipient' === field) && value.includes(',')) {
				result += ' [' + value.split(',').map(value => quote(value)).join(', ') + ']';
			} else if ('Size' === field) {
				result += ' ' + value;
			} else {
				result += ' ' + quote(value);
			}

			return StripSpaces(result);
		}

		return '/* @Error: empty condition value */ false';
	};

	// filterToSieveScript
	const filterToString = (filter, require) =>
	{
		let sTab = '    ',
			block = true,
			result = [],
			conditions = filter.conditions();

		const errorAction = type => result.push(sTab + '# @Error (' + type + '): empty action value');

		// Conditions
		if (1 < conditions.length) {
			result.push('Any' === filter.conditionsType()
				? 'if anyof('
				: 'if allof('
			);
			result.push(conditions.map(condition => sTab + conditionToString(condition, require)).join(',' + eol));
			result.push(')');
		} else if (conditions.length) {
			result.push('if ' + conditionToString(conditions[0], require));
		} else {
			block = false;
		}

		// actions
		block ? result.push('{') : (sTab = '');

		if (filter.markAsRead() && ['None','MoveTo','Forward'].includes(filter.actionType())) {
			require.imap4flags = 1;
			result.push(sTab + 'addflag "\\\\Seen";');
		}

		let value = filter.actionValue();
		value = value.length ? quote(value) : 0;
		switch (filter.actionType())
		{
			case 'None':
				break;
			case 'Discard':
				result.push(sTab + 'discard;');
				break;
			case 'Vacation':
				if (value) {
					require.vacation = 1;

					let days = 1,
						subject = '',
						addresses = '',
						paramValue = filter.actionValueSecond();

					if (paramValue.length) {
						subject = ':subject ' + quote(StripSpaces(paramValue)) + ' ';
					}

					paramValue = ('' + (filter.actionValueThird() || ''));
					if (paramValue.length) {
						days = Math.max(1, parseInt(paramValue, 10));
					}

					paramValue = ('' + (filter.actionValueFourth() || ''))
					if (paramValue.length) {
						paramValue = paramValue.split(',').map(email =>
							email.length ? quote(email) : ''
						).filter(email => email.length);
						if (paramValue.length) {
							addresses = ':addresses [' + paramValue.join(', ') + '] ';
						}
					}

					result.push(sTab + 'vacation :days ' + days + ' ' + addresses + subject + value + ';');
				} else {
					errorAction('vacation');
				}
				break;
			case 'Reject': {
				if (value) {
					require.reject = 1;
					result.push(sTab + 'reject ' + value + ';');
				} else {
					errorAction('reject');
				}
				break; }
			case 'Forward':
				if (value) {
					if (filter.keep()) {
						require.fileinto = 1;
						result.push(sTab + 'fileinto "INBOX";');
					}
					result.push(sTab + 'redirect ' + value + ';');
				} else {
					errorAction('redirect');
				}
				break;
			case 'MoveTo':
				if (value) {
					require.fileinto = 1;
					result.push(sTab + 'fileinto ' + value + ';');
				} else {
					errorAction('fileinto');
				}
				break;
		}

		filter.stop() && result.push(sTab + 'stop;');

		block && result.push('}');

		return result.join(eol);
	};

	filters.forEach(filter => {
		parts.push([
			'/*',
			'BEGIN:FILTER:' + filter.id,
			'BEGIN:HEADER',
			btoa(unescape(encodeURIComponent(JSON.stringify(filter)))).match(split).join(eol) + 'END:HEADER',
			'*/',
			filter.enabled() ? '' : '/* @Filter is disabled ',
			filterToString(filter, require),
			filter.enabled() ? '' : '*/',
			'/* END:FILTER */',
			''
		].join(eol));
	});

	require = Object.keys(require);
	return (require.length ? 'require ' + JSON.stringify(require) + ';' + eol : '') + eol + parts.join(eol);
}

// fileStringToCollection
export function rainloopScriptToFilters(script)
{
	let regex = /BEGIN:HEADER([\s\S]+?)END:HEADER/gm,
		filters = [],
		json,
		filter;
	if (script.length && script.includes('RAINLOOP:SIEVE')) {
		while ((json = regex.exec(script))) {
			json = decodeURIComponent(escape(atob(json[1].replace(/\s+/g, ''))));
			if (json && json.length && (json = JSON.parse(json))) {
				json['@Object'] = 'Object/Filter';
				filter = FilterModel.reviveFromJson(json);
				filter && filters.push(filter);
			}
		}
	}
	return filters;
}

const
	stringValues = list => (Array.isArray(list) ? list : [list]).map(item => item.value),

	matchTypes = {'': 'EqualTo', ':contains': 'Contains', ':regex': 'Regex'},

	// One header or address test as simple conditions, or null when it has no
	// equivalent. Several keys or headers only fit as separate conditions when
	// any of them may match.
	testToConditions = (test, any) => {
		let not = test instanceof NotTest;
		not && (test = test.test);
		if (test instanceof SizeTest) {
			return not ? null : [{Field: 'Size', Type: ':over' === test.mode ? 'Over' : 'Under', Value: '' + test.limit}];
		}
		let type = matchTypes[test.match_type],
			keys = stringValues(test.key_list || []);
		if (!type || test.comparator || !keys.length || (not && 'Regex' === type)) {
			return null;
		}
		if (test instanceof BodyTest) {
			return (!not && 'Contains' === type && (any || 1 === keys.length)
				&& ['', ':text', ':raw'].includes(test.body_transform))
				? keys.map(Value => ({Field: 'Body', Type: ':raw' === test.body_transform ? 'Raw' : 'Text', Value}))
				: null;
		}
		if (!(test instanceof HeaderTest || (test instanceof AddressTest && 'Contains' === type))
		 || ':all' !== test.address_part || test.last || test.index.value || test.mime || test.anychild) {
			return null;
		}
		not && (type = 'Not' + type);
		const names = stringValues(test.header_names),
			lower = names.map(name => name.toLowerCase()).sort().join(),
			// From and Recipient take a comma separated list of keys
			field = {from: 'From', 'cc,to': 'Recipient'}[lower];
		if (field) {
			return keys.some(key => key.includes(',')) ? null : [{Field: field, Type: type, Value: keys.join(',')}];
		}
		if (1 < names.length * keys.length && (not || !any)) {
			return null;
		}
		return names.flatMap(name => keys.map(Value => 'subject' === name.toLowerCase()
			? {Field: 'Subject', Type: type, Value}
			: {Field: 'Header', Type: type, Value, ValueSecond: name}
		));
	},

	// The actions of one rule as filter properties, or null when they have no
	// equivalent
	actionsToFilter = commands => {
		const filter = {ActionType: 'None', ActionValue: '', MarkAsRead: false, Keep: false, Stop: false},
			actions = commands.filter(cmd => !(cmd instanceof GrammarComment));
		let primary = 0;
		for (const cmd of actions) {
			if (filter.Stop) {
				return null;
			}
			if (cmd instanceof StopCommand) {
				filter.Stop = true;
			} else if (cmd instanceof AddFlagCommand) {
				if (primary || cmd.variablename
				 || '\\seen' !== stringValues(cmd.list_of_flags).join().replace(/\\\\/g, '\\').toLowerCase()) {
					return null;
				}
				filter.MarkAsRead = true;
			// Only a redirect that keeps a copy has two actions
			} else if (primary++ && !(cmd instanceof RedirectCommand
				&& 'MoveTo' === filter.ActionType && 'INBOX' === filter.ActionValue)) {
				return null;
			// fileinto with :copy or :create leaves the mailbox empty
			} else if (cmd instanceof FileIntoCommand && cmd.mailbox) {
				Object.assign(filter, {ActionType: 'MoveTo', ActionValue: cmd.mailbox});
			} else if (cmd instanceof RedirectCommand && cmd.address) {
				Object.assign(filter, {ActionType: 'Forward', ActionValue: cmd.address, Keep: 1 < primary});
			} else if (cmd instanceof DiscardCommand) {
				filter.ActionType = 'Discard';
			} else if (cmd instanceof RejectCommand) {
				Object.assign(filter, {ActionType: 'Reject', ActionValue: cmd.reason});
			} else if (cmd instanceof VacationCommand && !(0 < cmd.seconds) && !cmd.from && !cmd.handle && !cmd.mime) {
				Object.assign(filter, {
					ActionType: 'Vacation',
					ActionValue: cmd.reason,
					ActionValueSecond: cmd.subject,
					// 7 days when not given, as RFC 5230 suggests
					ActionValueThird: 0 < cmd.days ? '' + cmd.days : '7',
					ActionValueFourth: stringValues(cmd.addresses).join(',')
				});
			} else if (!(cmd instanceof KeepCommand)) {
				return null;
			}
		}
		return (filter.MarkAsRead && !['None', 'MoveTo', 'Forward'].includes(filter.ActionType)) ? null : filter;
	};

/**
 * The rules of a script another app wrote, such as Roundcube, as simple
 * filters. Each rule is one "if" with header, address, body or size tests and
 * the actions the simple editor has. The names of the rules that do not fit
 * are returned as lost.
 */
export function sieveScriptToFilters(script)
{
	const filters = [], lost = [];
	let name = '', count = 0, previous = null;
	parseScript(script).forEach(item => {
		if (item instanceof GrammarHashComment) {
			// Roundcube names its rules this way
			const match = item.value.match(/^rule:\[(.*)\]$/);
			match && (name = match[1]);
		} else if (item instanceof GrammarCommand && !(item instanceof RequireCommand)) {
			const label = name || i18n('POPUPS_SIEVE_SCRIPT/CONVERT_RULE', {N: ++count});
			let filter = null, test = item.test;
			name = '';
			// An elsif only runs on its own when the rule before it stops
			if (item instanceof IfCommand && (!(item instanceof ElsIfCommand) || previous?.Stop)) {
				let conditions = [], type = 'Any';
				if (test instanceof AnyOfTest || test instanceof AllOfTest) {
					test instanceof AllOfTest && (type = 'All');
					for (const sub of test.tests) {
						const add = testToConditions(sub, 'Any' === type);
						conditions = add && conditions && conditions.concat(add);
					}
				} else if (!(test instanceof TrueTest)) {
					conditions = testToConditions(test, true);
				}
				filter = conditions && actionsToFilter(item.commands);
				filter && Object.assign(filter, {
					'@Object': 'Object/Filter',
					ID: Jua.randomId(),
					Enabled: true,
					Name: label,
					ConditionsType: type,
					Conditions: conditions
				});
			}
			filter ? filters.push(FilterModel.reviveFromJson(filter)) : lost.push(label);
			previous = filter;
		}
	});
	return {filters, lost};
}

export class SieveScriptModel extends AbstractModel
{
	constructor() {
		super();

		this.addObservables({
			name: '',
			active: false,
			body: '',

			exists: false,
			nameError: false,
			askDelete: false,
			hasChanges: false
		});

		this.filters = koArrayWithDestroy();
//		this.saving = ko.observable(false).extend({ debounce: 200 });

		this.addSubscribables({
			name: () => this.hasChanges(true),
			filters: () => this.hasChanges(true),
			body: () => this.hasChanges(true)
		});
	}

	filtersToRaw() {
		return filtersToSieveScript(this.filters);
//		this.body(filtersToSieveScript(this.filters));
	}

	verify() {
		this.nameError(!this.name());
		return !this.nameError();
	}

	toJSON() {
		return {
			name: this.name,
			active: this.active,
			body: this.body
//			body: this.allowFilters() ? this.body() : this.filtersToRaw()
		};
	}

	/**
	 * Only 'rainloop.user' script supports filters
	 */
	allowFilters() {
		return SIEVE_FILE_NAME === this.name();
	}

	/**
	 * @static
	 * @param {FetchJsonScript} json
	 * @returns {?SieveScriptModel}
	 */
	static reviveFromJson(json) {
		const script = super.reviveFromJson(json);
		if (script) {
			if (script.allowFilters()) {
				script.filters(rainloopScriptToFilters(script.body()));
			}
			script.exists(true);
			script.hasChanges(false);
		}
		return script;
	}

}
