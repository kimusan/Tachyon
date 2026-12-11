<?php

// Run with: php test/deepl-translate-session.php
// Every DeepL action needs a session, also when users may not bring their own
// key (then nothing else in them asked for one).
define('APP_VERSION', 'test');
// Plugin configs are only held in memory here, nothing is written
define('APP_PRIVATE_DATA', sys_get_temp_dir().'/deepl-translate-session-'.getmypid().'/');
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});
require dirname(__DIR__).'/plugins/deepl-translate/index.php';

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

// No session: what core's getAccountFromToken() does then
class NoSessionActions extends \Tachyon\Actions
{
	public function __construct() {}
	public function getAccountFromToken(bool $bThrowExceptionOnFalse = true) : ?\Tachyon\Model\Account
	{
		if ($bThrowExceptionOnFalse) {
			throw new \Tachyon\Exceptions\ClientException(\Tachyon\Notifications::AuthError);
		}
		return null;
	}
}
class TestManager extends \Tachyon\Plugins\Manager
{
	public function __construct(private \Tachyon\Actions $actions) {}
	public function Actions() : \Tachyon\Actions { return $this->actions; }
	public function JsonResponseHelper(string $sFunctionName, $mData) : array { return ['Result' => $mData]; }
}

$actions = new NoSessionActions;
$plugin = new DeeplTranslatePlugin();
(new ReflectionProperty(\Tachyon\Plugins\AbstractPlugin::class, 'oPluginManager'))->setValue($plugin, new TestManager($actions));
$config = new \Tachyon\Config\Plugin('deepl-translate', (fn() => $this->configMapping())->call($plugin));
$config->Set('plugin', 'allow_user_key', false);
$plugin->SetPluginConfig($config);
(new ReflectionProperty(\Tachyon\Actions::class, 'aCurrentActionParams'))
	->setValue($actions, ['texts' => ['Hallo'], 'target' => 'EN-GB']);

foreach (['DoDeeplTranslate', 'DoDeeplUsage', 'DoDeeplLanguages', 'DoDeeplSettings'] as $action) {
	try {
		$plugin->{$action}();
		$refused = false;
	} catch (\Tachyon\Exceptions\ClientException $e) {
		$refused = \Tachyon\Notifications::AuthError === $e->getCode();
	}
	check($refused, "{$action} runs without a session");
}

echo "deepl-translate-session: ok\n";
