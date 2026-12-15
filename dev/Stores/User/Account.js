import { addObservablesTo, koArrayWithDestroy } from 'External/ko';
import { SettingsUserStore } from 'Stores/User/Settings';

export const AccountUserStore = koArrayWithDestroy();

addObservablesTo(AccountUserStore, {
	email: '',
	loading: false
});

// The account you are in gets its count from its own INBOX. Every other one,
// the main account included, asks the server, spread over 3 to 30 seconds so
// they do not all log in to IMAP at once.
AccountUserStore.fetchUnread = () =>
	SettingsUserStore.showUnreadCount()
	&& AccountUserStore.forEach(account =>
		account.email === AccountUserStore.email()
		|| setTimeout(() => account.fetchUnread(), Math.ceil(Math.random() * 10) * 3000)
	);
