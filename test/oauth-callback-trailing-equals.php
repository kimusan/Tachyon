<?php

// Run with: php test/oauth-callback-trailing-equals.php
// Some OpenID Connect providers (Pocket ID, for one) rebuild the redirect URI
// "?LoginOAuth2" as "?LoginOAuth2=&code=…". The first path was then
// "LoginOAuth2=" and the plugin's part hook was not found, so the login
// failed. (SnappyMail b0420e16f, 9bc2f9090)
namespace Tachyon {
	abstract class Api
	{
		public static array $set = [];
		public static function Config() : object
		{
			return new class {
				public function Get(string $section, string $name, $default = null) { return $default; }
				public function Set(string $section, string $name, $value) : void { Api::$set["{$section}.{$name}"] = $value; }
			};
		}
	}
}

namespace {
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

	foreach (['login-gmail' => ['LoginGMailPlugin', 'LoginGMail'], 'login-oauth2' => ['LoginOAuth2Plugin', 'LoginOAuth2'],
		'login-o365' => ['LoginO365Plugin', 'LoginO365']] as $dir => [$class, $hook]
	) {
		require dirname(__DIR__)."/plugins/{$dir}/index.php";
		$plugin = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		// How the plugin manager calls it: RunHook('filter.http-paths', [&$aPaths])
		$paths = ["{$hook}="];
		call_user_func_array([$plugin, 'httpPaths'], [&$paths]);
		check([$hook] === $paths, "{$dir}: \"?{$hook}=\" does not reach the part hook: ".json_encode($paths));
		$paths = ['Other='];
		call_user_func_array([$plugin, 'httpPaths'], [&$paths]);
		check(['Other='] === $paths, "{$dir}: other paths are changed");
	}

	echo "oauth-callback-trailing-equals: ok\n";
}
