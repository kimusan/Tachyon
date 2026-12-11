<?php

// Run with: php test/oauth2-address-claims.php
// The OAuth2 logins take an address the provider has verified, not one any
// tenant or user can type into a profile.
define('APP_VERSION', 'test');
// Plugin configs are only held in memory here, nothing is written
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/oauth2-address-claims-'.getmypid().'/');
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});
require dirname(__DIR__).'/plugins/login-o365/index.php';
require dirname(__DIR__).'/plugins/login-oauth2/index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

// login-o365: the address from the id_token's claims
$o365 = new LoginO365Plugin();
$config = new \Tachyon\Config\Plugin('login-o365', $o365->configMapping());
$o365->SetPluginConfig($config);
$identity = function (array $claims) use ($o365) {
	if (!method_exists($o365, 'identityFromClaims')) {
		// Before: the callback took email, else preferred_username, else upn
		return $claims['email'] ?? ($claims['preferred_username'] ?? ($claims['upn'] ?? ''));
	}
	try {
		return (fn() => $this->identityFromClaims($claims))->call($o365)[0];
	} catch (\RuntimeException $e) {
		return 'refused';
	}
};
$work = ['sub' => 's', 'tid' => '11111111-2222-3333-4444-555555555555', 'preferred_username' => 'me@attacker.example'];
check('refused' === $identity($work + ['email' => 'victim@company.example']),
	'an unverified email claim from a work tenant is taken as the login');
check('victim@company.example' === $identity($work + ['email' => 'victim@company.example', 'xms_edov' => true]),
	'a verified email claim is refused');
check('Me@Attacker.example' === $identity($work + ['email' => 'Me@Attacker.example']),
	'an email claim equal to the sign-in name is refused');
check('me@attacker.example' === $identity($work), 'the sign-in name alone is refused');
check('someone@outlook.com' === $identity(['sub' => 's', 'tid' => LoginO365Plugin::CONSUMER_TENANT,
	'email' => 'someone@outlook.com', 'preferred_username' => 'someone@outlook.com']), 'a personal account is refused');
$config->Set('plugin', 'allowed_tenants', '99999999-2222-3333-4444-555555555555');
check('refused' === $identity($work), 'a tenant outside allowed_tenants is let in');
$config->Set('plugin', 'allowed_tenants', '11111111-2222-3333-4444-555555555555 99999999-2222-3333-4444-555555555555');
check('me@attacker.example' === $identity($work), 'a listed tenant is refused');

// login-oauth2: the address from the userinfo endpoint
$oauth2 = new LoginOAuth2Plugin();
$oauth2->SetPluginConfig($config2 = new \Tachyon\Config\Plugin('login-oauth2', $oauth2->configMapping()));
$config2->Set('plugin', 'userinfo_uri', 'https://idp.example/userinfo');
$userinfo = function (array $info) use ($oauth2) {
	$client = new class ($info) extends \OAuth2\Client {
		public function __construct(private array $info) {}
		public function setAccessToken($token) {}
		public function fetch($protected_resource_url, $parameters = array(), $http_method = self::HTTP_METHOD_GET, array $http_headers = array(), $form_content_type = self::HTTP_FORM_CONTENT_TYPE_MULTIPART)
		{
			return ['code' => 200, 'result' => $this->info];
		}
	};
	try {
		return (fn() => $this->fetchIdentity($client, 'token'))->call($oauth2)['email'];
	} catch (\RuntimeException $e) {
		return 'refused';
	}
};
check('refused' === $userinfo(['sub' => '1', 'email' => 'victim@example.com', 'email_verified' => false]),
	'an unverified email is taken as the login');
check('refused' === $userinfo(['sub' => '1', 'email' => 'victim@example.com', 'email_verified' => 'false', 'preferred_username' => 'x@example.com']),
	'an unverified email is passed over for the user name');
check('me@example.com' === $userinfo(['sub' => '1', 'email' => 'me@example.com', 'email_verified' => true]),
	'a verified email is refused');
check('me@example.com' === $userinfo(['sub' => '1', 'email' => 'me@example.com']),
	'an email without email_verified is refused');

echo "oauth2-address-claims: ok\n";
