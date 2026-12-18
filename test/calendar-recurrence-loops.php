<?php

// Run with: php test/calendar-recurrence-loops.php
//
// Repeat rules that made Sabre's recurrence iterator loop forever, or walk to
// the year 9999, each time the event was expanded. Calendar data comes from
// outside (invitations, CalDAV), so one such event tied up a PHP worker on
// every calendar view. The vendored Sabre VObject carries fixes that are still
// pull requests upstream; this test covers them until the library syncs.
define('APP_VERSION', 'test');
spl_autoload_register(static function (string $class): void {
	$file = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/'.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

// A regression hangs instead of failing: end it.
set_time_limit(60);

use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/**
 * The first $count starts of a one-event calendar, walked with EventIterator
 * as the calendar view does. Fails when the walk takes longer than 5 s.
 */
function occurrences(string $rrule, string $dtstart = '20260105T100000Z', int $count = 3, string $extra = ''): array
{
	$oCalendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\n"
		."UID:loop@example.com\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:{$dtstart}\r\nDURATION:PT1H\r\n"
		."RRULE:{$rrule}\r\n{$extra}END:VEVENT\r\nEND:VCALENDAR\r\n");
	$fStart = microtime(true);
	$oIterator = new EventIterator($oCalendar, 'loop@example.com');
	$aResult = array();
	while ($oIterator->valid() && count($aResult) < $count) {
		$aResult[] = $oIterator->getDtStart()->format('Y-m-d H:i D');
		$oIterator->next();
	}
	check(microtime(true) - $fStart < 5, "{$rrule}: took more than 5 s");
	return $aResult;
}

function refused(string $rrule): bool
{
	try {
		occurrences($rrule);
	} catch (InvalidDataException $oException) {
		return true;
	}
	return false;
}

// BYHOUR outside 0 to 23 never matched: refused like an invalid BYMONTH
check(refused('FREQ=WEEKLY;BYHOUR=24'), 'weekly BYHOUR=24 accepted');
check(refused('FREQ=DAILY;BYHOUR=24'), 'daily BYHOUR=24 accepted');

// Zero-padded values were compared as strings with the unpadded hour and
// month, so they never matched. (A weekly BYHOUR without BYDAY repeats daily,
// sabre-io/vobject#808, so only the hour is checked there.)
$aWeekly = occurrences('FREQ=WEEKLY;BYHOUR=09', '20260105T090000Z');
check(3 === count($aWeekly) && 3 === count(preg_grep('/ 09:00 /', $aWeekly)), 'weekly BYHOUR=09');
check(occurrences('FREQ=YEARLY;BYMONTH=01;BYDAY=MO')
	=== ['2026-01-05 10:00 Mon', '2026-01-12 10:00 Mon', '2026-01-19 10:00 Mon'], 'yearly BYMONTH=01');

// The yearly BYYEARDAY loop with BYDAY never ended for a prefixed weekday
// (the prefix means nothing there), for SU, or for a day that never fits
check(occurrences('FREQ=YEARLY;BYYEARDAY=100;BYDAY=1MO', '20260101T100000Z')
	=== ['2026-01-01 10:00 Thu', '2034-04-10 10:00 Mon', '2040-04-09 10:00 Mon'], 'yearly BYYEARDAY with 1MO');
check(occurrences('FREQ=YEARLY;BYYEARDAY=100;BYDAY=SU', '20260101T100000Z')
	=== ['2026-01-01 10:00 Thu', '2028-04-09 10:00 Sun', '2033-04-10 10:00 Sun'], 'yearly BYYEARDAY with SU');
check(occurrences('FREQ=YEARLY;INTERVAL=400;BYYEARDAY=100;BYDAY=MO', '20260101T100000Z')
	=== ['2026-01-01 10:00 Thu'], 'yearly BYYEARDAY that never fits');

// Each entry of a long BYDAY list cost a walk through every month
check(occurrences('FREQ=MONTHLY;BYSETPOS=6;BYDAY='.implode(',', array_fill(0, 2000, 'MO')))
	=== ['2026-01-05 10:00 Mon'], 'long BYDAY list');

// The yearly BYWEEKNO branch read SU as the Sunday before the week
check(occurrences('FREQ=YEARLY;BYWEEKNO=20;BYDAY=SU')
	=== ['2026-01-05 10:00 Mon', '2026-05-17 10:00 Sun', '2027-05-23 10:00 Sun'], 'yearly BYWEEKNO with SU');

// BYMONTH limits every frequency but YEARLY (RFC 5545 3.3.10); it was ignored
// for HOURLY, WEEKLY, MONTHLY, and DAILY without BYDAY or BYHOUR
check(occurrences('FREQ=DAILY;BYMONTH=3')
	=== ['2026-01-05 10:00 Mon', '2026-03-01 10:00 Sun', '2026-03-02 10:00 Mon'], 'daily BYMONTH');
check(occurrences('FREQ=WEEKLY;BYMONTH=3')
	=== ['2026-01-05 10:00 Mon', '2026-03-02 10:00 Mon', '2026-03-09 10:00 Mon'], 'weekly BYMONTH');
check(occurrences('FREQ=MONTHLY;BYMONTH=3')
	=== ['2026-01-05 10:00 Mon', '2026-03-05 10:00 Thu', '2027-03-05 10:00 Fri'], 'monthly BYMONTH');
check(occurrences('FREQ=HOURLY;INTERVAL=12;BYMONTH=3')
	=== ['2026-01-05 10:00 Mon', '2026-03-01 10:00 Sun', '2026-03-01 22:00 Sun'], 'hourly BYMONTH');
// A month the rule never reaches ends the series instead of walking to 9999
check(occurrences('FREQ=MONTHLY;INTERVAL=12;BYMONTH=3') === ['2026-01-05 10:00 Mon'], 'unreachable BYMONTH');

// SECONDLY and MINUTELY never advanced, so an EXDATE on the start trapped the
// iterator; no calendar app makes them, so they are refused as invalid
check(refused('FREQ=MINUTELY'), 'minutely accepted');
check(refused('FREQ=SECONDLY;COUNT=5'), 'secondly accepted');
try {
	occurrences('FREQ=MINUTELY', '20260105T100000Z', 3, "EXDATE:20260105T100000Z\r\n");
	check(false, 'minutely with EXDATE accepted');
} catch (InvalidDataException $oException) {
}

echo "OK\n";
