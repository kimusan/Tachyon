<?php

// Run with: php test/integration-settings-escape.php
// The Nextcloud and ownCloud apps printed the saved email and password into
// value="..." as they were: a " in either ended the attribute and the rest
// became markup in the settings page. (SnappyMail c5c8698fb)

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$l = new class {
	public function t(string $text) : string { return $text; }
};
foreach (['nextcloud', 'owncloud'] as $app) {
	$_ = [
		'requesttoken' => 'token',
		'tachyon-email' => 'a"><script>alert(1)</script>@example.com',
		'tachyon-password' => 'pw"onfocus="alert(2)',
	];
	ob_start();
	include dirname(__DIR__)."/integrations/{$app}/tachyon/templates/personal_settings.php";
	$html = ob_get_clean();
	check(!str_contains($html, '<script>alert(1)'), "{$app}: the email breaks out of its attribute");
	check(!str_contains($html, '"onfocus="'), "{$app}: the password breaks out of its attribute");
	check(str_contains($html, 'value="a&quot;&gt;&lt;script&gt;'), "{$app}: the email is not shown escaped");
}

echo "integration-settings-escape: ok\n";
