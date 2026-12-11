<?php

// Run with: php test/change-password-ldap-dn.php
// change-password's LDAP driver escapes what goes into the user's DN.

// The connection settings read the TLS defaults through Tachyon\Api, which
// needs the whole application: a stand-in.
namespace Tachyon {
	abstract class Api
	{
		public static function Config() : object
		{
			return new class {
				public function Get(string $section, string $name, $default = null) { return $default; }
			};
		}
	}
}

namespace {
	define('APP_VERSION', 'test');
	// Plugin configs are only held in memory here, nothing is written
	define('APP_PRIVATE_DATA', sys_get_temp_dir().'/change-password-ldap-dn-'.getmypid().'/');
	spl_autoload_register(static function (string $class): void {
		$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
		$file = str_starts_with($class, 'Tachyon\\Util\\')
			? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
			: $base.str_replace('\\', '/', $class).'.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
	require dirname(__DIR__).'/plugins/change-password/drivers/ldap.php';

	function check(bool $condition, string $message): void
	{
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	$dn = function (string $format, string $login, string $email) {
		$account = (new ReflectionClass(\Tachyon\Model\MainAccount::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'sEmail'))->setValue($account, $email);
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'sImapUser'))->setValue($account, $login);
		$domain = new \Tachyon\Model\Domain('example.com');
		$domain->ImapSettings()->host = 'mail.example.com';
		(new ReflectionProperty(\Tachyon\Model\Account::class, 'oDomain'))->setValue($account, $domain);
		$config = new \Tachyon\Config\Plugin('change-password', ChangePasswordDriverLDAP::configMapping());
		$config->Set('plugin', 'ldap_user_dn_format', $format);
		$driver = new ChangePasswordDriverLDAP($config, new \MailSo\Log\Logger(false));
		if (method_exists($driver, 'userDn')) {
			return $driver->userDn($account);
		}
		// Before: the DN was built inside ChangePassword() the same way, unescaped
		return strtr($format, ['{imap:login}' => $login, '{email}' => $email,
			'{domain:dc}' => 'dc='.strtr('example.com', ['.' => ',dc='])]);
	};

	check('uid=jo,ou=Users,dc=example,dc=com' === $dn('uid={imap:login},ou=Users,{domain:dc}', 'jo', 'jo@example.com'),
		'a plain login is changed');
	$out = $dn('uid={imap:login},ou=Users,{domain:dc}', 'admin,ou=Admins', 'x@example.com');
	check('uid=admin\\2cou\\3dAdmins,ou=Users,dc=example,dc=com' === $out, 'a comma in the login names another entry: '.$out);
	$out = $dn('mail={email},ou=Users,{domain:dc}', 'x', 'a+uid=b@example.com');
	check('mail=a\\2buid\\3db@example.com,ou=Users,dc=example,dc=com' === $out, 'a + or = in the address is not escaped: '.$out);

	echo "change-password-ldap-dn: ok\n";
}
