<?php

// Run with: php test/itip-organizer-check.php
//
// Invitations were matched to the stored event by UID alone. A CANCEL with that
// UID removed it, accepting a REQUEST replaced it with the message's copy, and
// declining removed it, whoever sent the message. Every attendee knows the
// UID, so any of them could take a meeting out of someone's calendar or move
// it, with one click on the invitation. Only the stored invitation's organizer
// may now (RFC 5546 3.2); the user's own events are never touched.
define('APP_VERSION', 'test');
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

use Tachyon\Providers\Calendar\Invitation;

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

const ME = ['me@example.com', 'alias@example.com'];

function ical(string $method, ?string $organizer, string $uid = 'meeting-1@example.com'): string
{
	return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nMETHOD:{$method}\r\n"
		. "BEGIN:VEVENT\r\nUID:{$uid}\r\nDTSTAMP:20261201T100000Z\r\nDTSTART:20261210T100000Z\r\nDTEND:20261210T110000Z\r\n"
		. "SUMMARY:Meeting\r\nSEQUENCE:0\r\n"
		. (null === $organizer ? '' : "ORGANIZER;CN=Organizer:{$organizer}\r\n")
		. "ATTENDEE;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:me@example.com\r\n"
		. "ATTENDEE;PARTSTAT=ACCEPTED:mailto:other@example.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
}

function stored(?string $organizer): \Sabre\VObject\Component\VCalendar
{
	return \Sabre\VObject\Reader::read(ical('REQUEST', $organizer));
}

$fromOrganizer = stored('mailto:organizer@example.com');

// The organizer may update and cancel, in any case of the address
foreach (['REQUEST', 'CANCEL'] as $method) {
	check(Invitation::fromIcal(ical($method, 'mailto:organizer@example.com'))->MayChange($fromOrganizer, ME),
		"$method from the organizer refused");
	check(Invitation::fromIcal(ical($method, 'MAILTO:Organizer@Example.com'))->MayChange($fromOrganizer, ME),
		"$method from the organizer in another case refused");
}

// Another attendee, or anyone else, may not
foreach (['REQUEST', 'CANCEL'] as $method) {
	foreach (['mailto:other@example.com', 'mailto:attacker@example.net'] as $sender) {
		check(!Invitation::fromIcal(ical($method, $sender))->MayChange($fromOrganizer, ME), "$method from $sender may change the event");
	}
	check(!Invitation::fromIcal(ical($method, null))->MayChange($fromOrganizer, ME), "$method without an organizer may change the event");
}

// iCloud: the stored organizer is a principal path with EMAIL=
$icloud = \Sabre\VObject\Reader::read(str_replace('ORGANIZER;CN=Organizer:mailto:organizer@example.com',
	'ORGANIZER;CN=Organizer;EMAIL=organizer@example.com:/1234/principal/', ical('REQUEST', 'mailto:organizer@example.com')));
check(Invitation::fromIcal(ical('CANCEL', 'mailto:organizer@example.com'))->MayChange($icloud, ME), 'EMAIL= of the stored organizer not read');

// The user's own events: organised by them, or without an organizer
foreach (['mailto:me@example.com', 'mailto:ALIAS@example.com'] as $own) {
	check(!Invitation::fromIcal(ical('CANCEL', $own))->MayChange(stored($own), ME), "an event organised by $own was changed");
}
check(!Invitation::fromIcal(ical('CANCEL', 'mailto:organizer@example.com'))->MayChange(stored(null), ME),
	'an event without an organizer was changed');

// Every path that writes or deletes the stored event asks first
$src = file_get_contents(dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/Tachyon/Actions/Calendar.php');
$method = static function (string $name) use ($src) : string {
	check((bool) preg_match('/function '.$name.'\(.*?\n\t\}/s', $src, $m), "$name() not found");
	return $m[0];
};
$store = $method('storeInvitationAnswer');
$check = strpos($store, 'invitationMayChange(');
check(false !== $check && $check < strpos($store, "'DECLINED' === \$sPartstat") && $check < strpos($store, 'StoredCopy('),
	'storeInvitationAnswer() does not check the organizer before it deletes or replaces the event');
$remove = $method('DoCalendarInvitationRemove');
$check = strpos($remove, 'invitationMayChange(');
check(false !== $check && $check < strpos($remove, 'WithoutDates(') && $check < strpos($remove, 'DeleteEvent('),
	'DoCalendarInvitationRemove() does not check the organizer before it removes the event');
$describe = $method('describeInvitation');
check(str_contains($describe, 'invitationMayChange(') && str_contains($describe, "'CanStore' => !\$bForeign"),
	'describeInvitation() offers to store over another organizer\'s event');
check(str_contains($method('invitationMayChange'), '$oStored && $oInvitation->MayChange('),
	'an unreadable stored event is not protected');

echo "ok\n";
