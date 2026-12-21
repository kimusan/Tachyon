import ko from 'ko';
import { koComputable, addObservablesTo } from 'External/ko';

import { LayoutSideView, LayoutBottomView } from 'Common/EnumsUser';
import { pInt } from 'Common/Utils';
import { $htmlCL, SettingsGet, fireEvent } from 'Common/Globals';
import { ThemeStore } from 'Stores/Theme';
import { FolderUserStore } from 'Stores/User/Folder';

export const SettingsUserStore = new class {
	constructor() {
		const self = this;

		self.messagesPerPage = ko.observable(25).extend({ debounce: 999 });
		// Ceiling the server will accept, derived from the admin's setting
		self.messagesPerPageMax = ko.observable(100);
		self.checkMailInterval = ko.observable(15).extend({ debounce: 999 });
		self.messageReadDelay = ko.observable(5).extend({ debounce: 999 });

		addObservablesTo(self, {
			viewHTML: 1,
			viewImages: 0,
			viewImagesWhitelist: '',
			removeColors: 0,
			allowStyles: 0,
			collapseBlockquotes: 1,
			maxBlockquotesLevel: 0,
			listInlineAttachments: 0,
			simpleAttachmentsList: 0,
			useCheckboxesInList: 1,
			listGrouped: 0,
			messageListPreviewLines: 0,
			listShowEmail: 0,
			listShowAuth: 0,
			listShowSpam: 0,
			listHighlightUnread: 0,
			showNextMessage: 0,
			allowDraftAutosave: 1,
			undoSendDelay: 0,
			useThreads: 0,
			calendarWeekNumbers: 0,
			calendarFirstDay: 1,
			dateFormat: '',
			defaultSort: '',
			threadAlgorithm: '',
			replySameFolder: 0,
			replyFromAlias: 0,
			hideUnsubscribed: 0,
			hideDeleted: 1,
			unhideKolabFolders: 0,
			autoLogout: 0,
			keyPassForget: 15,
			showUnreadCount: 0,
			messageNewWindow: 0,
			messageDblclickFullscreen: 1,
			messageReadAuto: 0,

			requestReadReceipt: 0,
			requestDsn: 0,
			requireTLS: 0,
			pgpSign: 0,
			pgpEncrypt: 0,
			allowSpellcheck: 0,

			layout: 1,
			editorDefaultType: 'Html',
			editorWysiwyg: 'Squire',
			markdown: 0,
			msgDefaultAction: 1
		});

		self.init();

		self.usePreviewPane = koComputable(() => ThemeStore.isMobile() ? 0 : self.layout());

		const toggleLayout = () => {
			const value = self.usePreviewPane();
			$htmlCL.toggle('sm-msgView-side', LayoutSideView === value);
			$htmlCL.toggle('sm-msgView-bottom', LayoutBottomView === value);
			fireEvent('rl-layout', value);
		};
		self.layout.subscribe(toggleLayout);
		ThemeStore.isMobile.subscribe(toggleLayout);
		toggleLayout();

		let iAutoLogoutTimer, iKeepAlive = Date.now();
		self.delayLogout = (() => {
			clearTimeout(iAutoLogoutTimer);
			if (0 < self.autoLogout() && !SettingsGet('accountSignMe')) {
				iAutoLogoutTimer = setTimeout(
					rl.app.logout,
					self.autoLogout() * 60000
				);
				// The server ends a session after autoLogout minutes without a request
				// (#185), and typing a long message sends none, so tell it we are here.
				if (60000 < Date.now() - iKeepAlive) {
					iKeepAlive = Date.now();
					rl.app.Remote.request('Ping');
				}
			}
		}).throttle(5000);
	}

	init() {
		const self = this;

		[
			'EditorDefaultType',
			'editorWysiwyg',
			'messageNewWindow',
			'messageDblclickFullscreen',
			'messageReadAuto',
			'MsgDefaultAction',
			'ViewHTML',
			'ViewImages',
			'ViewImagesWhitelist',
			'RemoveColors',
			'AllowStyles',
			'CollapseBlockquotes',
			'MaxBlockquotesLevel',
			'ListInlineAttachments',
			'simpleAttachmentsList',
			'UseCheckboxesInList',
			'listGrouped',
			'listShowEmail',
			'listShowAuth',
			'listShowSpam',
			'listHighlightUnread',
			'showNextMessage',
			'AllowDraftAutosave',
			'UndoSendDelay',
			'useThreads',
			'calendarWeekNumbers',
			'calendarFirstDay',
			'dateFormat',
			'defaultSort',
			'threadAlgorithm',
			'ReplySameFolder',
			'ReplyFromAlias',
			'HideUnsubscribed',
			'HideDeleted',
			'ShowUnreadCount',
			'UnhideKolabFolders',
			'requestReadReceipt',
			'requestDsn',
			'requireTLS',
			'pgpSign',
			'pgpEncrypt',
			'allowSpellcheck',
			'markdown'
/*
			'MessagesPerPage',
			'MessageReadDelay',
			'SoundNotification',
			'NotificationSound',
			'DesktopNotifications',
			'Layout',
			'AutoLogout',
			'ContactsAutosave',
			'contactsAllowed',
			'CheckMailInterval',
			'SentFolder',
			'DraftsFolder',
			'JunkFolder',
			'TrashFolder',
			'ArchiveFolder',
			'hourCycle',
			'Resizer4Width',
			'Resizer5Width',
			'Resizer5Height',
			'fontSansSerif',
			'fontSerif',
			'fontMono',
			'userBackgroundName',
			'userBackgroundHash',
			'autoVerifySignatures',
			'allowLanguagesOnSettings',
			'attachmentLimit',
			'Theme',
			'language',
			'clientLanguage',
			'StaticLibsJs',
*/
		].forEach(name => {
			let value = SettingsGet(name);
			name = name[0].toLowerCase() + name.slice(1);
			self[name](value);
		});

		self.layout(pInt(SettingsGet('Layout')));
		self.messagesPerPage(pInt(SettingsGet('MessagesPerPage')));
		self.messageListPreviewLines(pInt(SettingsGet('messageListPreviewLines')));
		self.messagesPerPageMax(pInt(SettingsGet('MessagesPerPageMax')) || 100);
		self.checkMailInterval(pInt(SettingsGet('CheckMailInterval')));
		self.messageReadDelay(pInt(SettingsGet('MessageReadDelay')));
		self.autoLogout(pInt(SettingsGet('AutoLogout')));
		self.keyPassForget(pInt(SettingsGet('keyPassForget')));

		FolderUserStore.sortMode(self.defaultSort());
	}
};
