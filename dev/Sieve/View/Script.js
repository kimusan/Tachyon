import { FilterModel } from 'Sieve/Model/Filter';
import {
	SieveScriptModel,
	SIEVE_FILE_NAME,
	filtersToSieveScript,
	rainloopScriptToFilters,
	sieveScriptToFilters
} from 'Sieve/Model/Script';

import { FilterPopupView } from 'Sieve/View/Filter';

import { parseScript } from 'Sieve/Parser';

import { availableActions, availableControls, availableTests } from 'Sieve/Commands';

import {
	capa,
	scripts,
	getNotification,
	i18n,
	Remote
} from 'Sieve/Utils';

// Comments and blank lines aside, as the header names the app that wrote it
const sieveCode = body => body.replace(/^\s*#.*$/gm, '').replace(/\s+/g, ' ').trim();

export class SieveScriptPopupView extends rl.pluginPopupView {
	constructor() {
		super('SieveScript');

		this.addObservables({
			saveError: false,
			errorText: '',
			rawActive: false,
			script: null,
			saving: false,

			sieveCapabilities: '',
			availableActions: '',
			availableControls: '',
			availableTests: ''
		});

		this.filterForDeletion = ko.observable(null).askDeleteHelper();
	}

	validateScript() {
		try {
			this.errorText('');
			parseScript(this.script().body());
		} catch (e) {
			this.errorText(e.message);
		}
	}

	saveScript() {
		let self = this,
			script = self.script();
		if (!self.saving()/* && script.hasChanges()*/) {
			this.errorText('');
			self.saveError(false);

			if (!script.verify()) {
				return;
			}

			if (!script.exists() && scripts.find(item => item.name() === script.name())) {
				script.nameError(true);
				return;
			}

			try {
				parseScript(script.body());
			} catch (e) {
				this.errorText(e.message);
				return;
			}

			self.saving(true);

			if (script.allowFilters()) {
				script.body(script.filtersToRaw());
			}

			Remote.request('FiltersScriptSave',
				(iError, data) => {
					self.saving(false);

					if (iError) {
						self.saveError(true);
						self.errorText(data?.messageAdditional || getNotification(iError));
					} else {
						script.exists() || scripts.push(script);
						script.exists(true);
						script.hasChanges(false);
						if (script.activateOnSave) {
							delete script.activateOnSave;
							self.activate(script);
						}
//						this.close();
					}
				},
				script.toJSON()
			);
		}
	}

	activate(script) {
		const name = script.name();
		Remote.request('FiltersScriptActivate',
			(iError, data) => iError
				? this.errorText(data?.messageAdditional || getNotification(iError))
				: scripts.forEach(item => item.active(item.name() === name)),
			{name: name}
		);
	}

	/**
	 * The simple script as an advanced one, a new script with its Sieve code.
	 * The simple script stays as it is on the server.
	 */
	convertToAdvanced() {
		const simple = this.script(),
			script = new SieveScriptModel();
		script.name('filters');
		script.body(simple.filtersToRaw());
		script.activateOnSave = simple.active();
		this.script(script);
		this.rawActive(true);
		this.saveError(false);
		this.errorText('');
	}

	/**
	 * A script the simple editor wrote is read back from the filter data in its
	 * comments. Any other script, such as one from Roundcube, is parsed rule by
	 * rule. Anything that does not fit is lost, so say so first.
	 */
	convertToSimple() {
		const script = this.script(),
			body = script.body();
		let filters, lost = [];
		this.errorText('');
		try {
			if (body.includes('RAINLOOP:SIEVE')) {
				filters = rainloopScriptToFilters(body);
			} else {
				({filters, lost} = sieveScriptToFilters(body));
			}
		} catch (e) {
			this.errorText(e.message);
			return;
		}
		if (!filters.length) {
			this.errorText(i18n('POPUPS_SIEVE_SCRIPT/CONVERT_NO_FILTERS'));
			return;
		}
		let simple = scripts.find(item => item.allowFilters()),
			desc = [i18n('POPUPS_SIEVE_SCRIPT/CONVERT_TO_SIMPLE_DESC', {COUNT: filters.length})];
		if (lost.length) {
			// The names come from the script, and the dialog shows HTML
			desc.push(i18n('POPUPS_SIEVE_SCRIPT/CONVERT_LOST_RULES', {
				RULES: lost.map(name => name.replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';')).join(', ')
			}));
		} else if (body.includes('RAINLOOP:SIEVE') && sieveCode(body) !== sieveCode(filtersToSieveScript(filters))) {
			desc.push(i18n('POPUPS_SIEVE_SCRIPT/CONVERT_LOSES'));
		}
		simple?.filters().length && desc.push(i18n('POPUPS_SIEVE_SCRIPT/CONVERT_REPLACES'));
		rl.app.ask.showModal([
			desc.map(line => '<p>' + line + '</p>').join(''),
			() => {
				if (!simple) {
					simple = new SieveScriptModel();
					simple.name(SIEVE_FILE_NAME);
				}
				simple.filters(filters);
				simple.body(simple.filtersToRaw());
				simple.activateOnSave = script.active();
				this.script(simple);
				this.rawActive(false);
				this.saveScript();
			}
		]);
	}

	deleteFilter(filter) {
		this.script().filters.remove(filter);
	}

	addFilter() {
		/* this = SieveScriptModel */
		const filter = new FilterModel();
		filter.generateID();
		FilterPopupView.showModal([
			filter,
			() => this.filters.push(filter.assignTo())
		]);
	}

	editFilter(filter) {
		const clonedFilter = filter.assignTo();
		FilterPopupView.showModal([
			clonedFilter,
			() => {
				clonedFilter.assignTo(filter);
				const script = this.script();
				script.hasChanges(script.body() != script.filtersToRaw());
			},
			true
		]);
	}

	toggleFiltersRaw() {
		const script = this.script(), notRaw = !this.rawActive();
		notRaw && script.body(script.filtersToRaw());
		this.rawActive(notRaw);
	}

	onBuild(oDom) {
		oDom.addEventListener('click', event => {
			const el = event.target.closestWithin('td.e-action', oDom),
				filter = el && ko.dataFor(el);
			filter && this.editFilter(filter);
		});
		// The popup is translated when it opens. A conversion swaps the script
		// while it is open, and everything inside "with: script" is rendered anew.
		this.script.subscribe(() => ko.bindingHandlers.i18nUpdate.update(oDom, () => 0));
	}

	beforeShow(oScript) {
//	onShow(oScript) {
		this.sieveCapabilities(capa.join(' '));
		this.availableActions([...Object.keys(availableActions())].join(', '));
		this.availableControls([...Object.keys(availableControls())].join(', '));
		this.availableTests([...Object.keys(availableTests())].join(', '));

		oScript = oScript || new SieveScriptModel();
		this.script(oScript);
		this.rawActive(!oScript.allowFilters());
		this.saveError(false);
		this.errorText('');

/*
		// TODO: Sieve GUI
		let tree = parseScript(oScript.body(), oScript.name());
		console.dir(tree);
		console.log(tree.join('\r\n'));
*/
	}
}
