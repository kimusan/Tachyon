<?php

// Run with: php test/caldav-single-calendar-url.php
// Issue #260. A CalDAV URL naming one calendar, such as Nextcloud's
// .../calendars/user1/personal/, synced every calendar of the account:
// discovery walked to the calendar home set and listed all of them. A URL
// that is itself a calendar now syncs that calendar only.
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

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

const CAL = '{urn:ietf:params:xml:ns:caldav}calendar';
const HOME_SET = '{urn:ietf:params:xml:ns:caldav}calendar-home-set';
const HOME = '/remote.php/dav/calendars/user1/';

// A Nextcloud-like server with two calendars and an event in each
class FakeClient extends \Tachyon\Util\DAV\Client
{
	public array $depths = [];

	public function __construct() {}

	public function propFind(string $url, array $properties, int $depth = 0) : array
	{
		$this->depths[] = [$url, $depth];
		$principal = ['{DAV:}current-user-principal' => ['{DAV:}href' => '/remote.php/dav/principals/users/user1/']];
		$calendar = fn(string $name) => ['{DAV:}resourcetype' => ['{DAV:}collection', CAL], '{DAV:}displayname' => $name];
		$tree = [
			'/remote.php/dav/principals/users/user1/' => [
				'/remote.php/dav/principals/users/user1/' => $principal + [HOME_SET => ['{DAV:}href' => HOME]]
			],
			HOME => [
				HOME => ['{DAV:}resourcetype' => ['{DAV:}collection']] + $principal,
				HOME.'personal/' => $calendar('Personal'),
				HOME.'work/' => $calendar('Work')
			],
			HOME.'personal/' => [
				HOME.'personal/' => $calendar('Personal'),
				HOME.'personal/a.ics' => ['{DAV:}resourcetype' => [], '{DAV:}getetag' => '"1"']
			],
			'/remote.php/dav/' => [
				'/remote.php/dav/' => ['{DAV:}resourcetype' => ['{DAV:}collection']] + $principal
			]
		];
		// Nextcloud redirects .well-known/caldav to the DAV root
		$listing = $tree['/.well-known/caldav' === $url ? '/remote.php/dav/' : $url] ?? [];
		return 0 === $depth ? \array_slice($listing, 0, 1, true) : $listing;
	}
}

$provider = new class {
	use \Tachyon\Providers\Calendar\CalDAV;
	public function logException($e) {}
	public function logWrite(...$a) {}
	public function paths(FakeClient $client, string $path) : array
	{
		return \array_keys($this->getCalendarPaths($client, $path, 'user1', 'secret'));
	}
};

// The report: a URL naming the personal calendar
$client = new FakeClient;
check([HOME.'personal/'] === $provider->paths($client, HOME.'personal/'), 'a calendar URL syncs other calendars');
check(!\in_array([HOME.'personal/', 1], $client->depths, true), 'a calendar URL is listed at depth 1, every event with it');

// The home set and the server root still find every calendar
check([HOME.'personal/', HOME.'work/'] === $provider->paths(new FakeClient, HOME), 'the home set lost a calendar');
check([HOME.'personal/', HOME.'work/'] === $provider->paths(new FakeClient, '/remote.php/dav/'), 'discovery from the root lost a calendar');

echo "caldav-single-calendar-url: ok\n";
