<?php

/**
 * @file tests/settings_save.php
 *
 * Saves the settings form in a request of its own, as OJS does (the form is
 * not opened first), with small stand-ins for the OJS classes it uses.
 * Run: php tests/settings_save.php   (exit code 1 when it fails)
 */

$root = dirname(__DIR__);
spl_autoload_register(function ($class) use ($root) {
    $file = "$root/classes/" . str_replace('\\', '/', substr($class, strlen('EducativeGate\\'))) . '.php';
    if (strpos($class, 'EducativeGate\\') === 0 && is_file($file)) {
        require_once $file;
    }
});
function import($name) {}
function __($key, $params = [], $locale = null) { return "$locale $key"; }
class AppLocale { public static function __callStatic($n, $a) {} public static function getLocale() { return 'en_US'; } }
class PluginRegistry { public static function getPlugin($c, $n) { return new FakePlugin(); } }
class FormValidatorCustom { public function __construct(...$a) {} }
class FormValidatorRegExp extends FormValidatorCustom {}
class FormValidatorPost extends FormValidatorCustom {}
class FormValidatorCSRF extends FormValidatorCustom {}
class Form
{
    public $_data = [];
    public function __construct($template) {}
    public function addCheck($check) {}
    public function getData($name) { return $this->_data[$name] ?? null; }
    public function execute(...$args) {}
}
class FakePlugin
{
    public $saved = [];
    public function getTemplateResource($t) { return $t; }
    public function addLocaleData($l = null) {}
    public function updateSetting($context, $name, $value, $type) { $this->saved[$name] = $value; }
}
class EducativeGatePlugin extends FakePlugin {}

require_once "$root/EducativeGateSettingsForm.inc.php";
$plugin = new FakePlugin();
$form = new EducativeGateSettingsForm($plugin, 1);
foreach (\EducativeGate\EducativeGateSettings::DEFINITIONS as $name => $def) {
    $form->_data[$name] = $def[1];
}
$form->_data['keywordsMax'] = '5';
$form->_data['messageLanguage'] = 'id_ID';
$form->_data['emailReviseSubject'] = 'My own subject';
$form->execute();
$lost = array_diff(array_keys(\EducativeGate\EducativeGateSettings::DEFINITIONS), array_keys($plugin->saved));
$ok = !$lost && $plugin->saved['keywordsMax'] === 5 && $plugin->saved['messageLanguage'] === 'id_ID' && $plugin->saved['emailReviseSubject'] === 'My own subject';
echo ($ok ? 'ok   ' : 'FAIL ') . 'settings: every setting is saved' . ($lost ? ' — not saved: ' . implode(', ', $lost) : '') . "\n";
exit($ok ? 0 : 1);
