<?php

// Run with: php test/admin-appdata-key.php
// /?/AdminAppData answers anyone, before any login, and it carried
// admin_panel.key: the path an operator set to hide the admin panel.

$_ENV['TACHYON_INCLUDE_AS_API'] = true;
require __DIR__ . '/../index.php';

// Tachyon's exception handler ends with status 0, so fail explicitly
function check(bool $condition, string $message): void
{
	if (!$condition) {
		fwrite(STDERR, "admin-appdata-key: {$message}\n");
		exit(1);
	}
}

$oActions = \Tachyon\Api::Actions();
\Tachyon\Api::Config()->Set('admin_panel', 'key', 'hidden-admin-key');
// Without one, an anonymous AdminAppData generates and saves an admin password
\Tachyon\Api::Config()->Set('security', 'admin_password', password_hash('secret', PASSWORD_DEFAULT));
$aResult = [];
\Tachyon\ActionsAdmin::AdminAppData($oActions, $aResult);
check(false === $aResult['Auth'], 'the test is not anonymous');
check(!str_contains(json_encode($aResult), 'hidden-admin-key'), 'AdminAppData gives the admin panel key to anyone');

echo "admin-appdata-key: ok\n";
