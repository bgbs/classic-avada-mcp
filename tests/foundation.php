<?php
declare(strict_types=1);

// Isolated contract tests. These stubs are not a substitute for WordPress,
// the official MCP Adapter, or licensed Avada integration tests.
function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$GLOBALS['hooks'] = [];
$GLOBALS['abilities'] = [];
$GLOBALS['logged_in'] = false;
$GLOBALS['admin'] = false;
$GLOBALS['template'] = 'Avada';
function add_action($hook, $callback): void { $GLOBALS['hooks'][$hook][] = $callback; }
function wp_register_ability_category($name, $args): void { $GLOBALS['category'] = $name; }
function wp_register_ability($name, $args): void { $GLOBALS['abilities'][$name] = $args; }
function is_user_logged_in(): bool { return $GLOBALS['logged_in']; }
function current_user_can($cap): bool { return $cap === 'manage_options' && $GLOBALS['admin']; }
function wp_strip_all_tags($value): string { return strip_tags($value); }
function get_template(): string { return $GLOBALS['template']; }
function wp_get_theme($template) { return new class { public function get($key) { return '7.17.2'; } }; }
function get_bloginfo($key): string { return '6.9'; }
function get_plugins(): array { return ['fusion-builder/fusion-builder.php' => ['Version' => '3.17.2']]; }
function is_plugin_active($file): bool { return $file === 'fusion-builder/fusion-builder.php'; }
function fusion_builder_map(): void {}
class WP_Error { public function __construct(public $code, public $message) {} }
class Avada_Options {
    public static function get_option_fields(): array {
        return [
            'site_width' => ['id' => 'site_width', 'title' => 'Site Width', 'type' => 'dimension', 'default' => '1200px'],
            'api_key' => ['id' => 'api_key', 'title' => 'API Key', 'default' => 'TEST_SECRET'],
            'visibility_small' => ['id' => 'visibility_small', 'title' => 'Small breakpoint', 'type' => 'slider', 'default' => 640],
        ];
    }
}

require __DIR__ . '/../src/Foundation/RuntimeContext.php';
require __DIR__ . '/../src/Foundation/SchemaProjection.php';
require __DIR__ . '/../src/Foundation/GlobalDesign.php';
require __DIR__ . '/../src/Foundation/RegistryInspector.php';
require __DIR__ . '/../src/Avada/NativeLayout.php';
require __DIR__ . '/../src/Foundation/PagePreview.php';
require __DIR__ . '/../src/Foundation/PageReadGuard.php';
require __DIR__ . '/../src/Foundation/PageOptions.php';
require __DIR__ . '/../src/Foundation/BuilderInventory.php';
require __DIR__ . '/../src/Foundation/ElementPreview.php';
require __DIR__ . '/../src/Foundation/ChangeGate.php';
require __DIR__ . '/../src/Foundation/LayoutPreview.php';
require __DIR__ . '/../src/Foundation/MenuPreview.php';
require __DIR__ . '/../src/Foundation/BuilderSettings.php';
require __DIR__ . '/../src/Foundation/BuilderContent.php';
require __DIR__ . '/../src/Foundation/DraftPreview.php';
require __DIR__ . '/../src/Foundation/DraftWriteGate.php';
require __DIR__ . '/../src/Foundation/AbilityRegistrar.php';
require __DIR__ . '/../src/Plugin.php';

use AvadaMcp\Foundation\AbilityRegistrar;
use AvadaMcp\Foundation\RegistryInspector;
use AvadaMcp\Foundation\RuntimeContext;
use AvadaMcp\Plugin;

$registrar = new AbilityRegistrar();
Plugin::instance()->boot();
Plugin::instance()->boot();
check(count($GLOBALS['hooks']) === 3 && count($GLOBALS['hooks']['mcp_adapter_init']) === 1, 'Boot registers only the three new hooks once.');
check(!isset($GLOBALS['hooks']['rest_api_init']), 'Legacy endpoint must not be registered.');

$registrar->register_category();
$registrar->register_abilities();
check($GLOBALS['category'] === 'classic-avada', 'Category registration failed.');
check(array_keys($GLOBALS['abilities']) === AbilityRegistrar::TOOLS, 'Unexpected tool registration.');
foreach ($GLOBALS['abilities'] as $ability) {
    check($ability['meta']['annotations']['readonly'] === true, 'Ability not marked read-only.');
    check($ability['meta']['show_in_rest'] === false && $ability['meta']['public'] === false && $ability['meta']['mcp']['public'] === false, 'Only the dedicated server should expose these abilities.');
    check(!($ability['permission_callback'])(), 'Anonymous access must fail.');
}
$GLOBALS['logged_in'] = true;
check(!AbilityRegistrar::authorized(), 'Non-admin must fail.');
$GLOBALS['admin'] = true;
check(AbilityRegistrar::authorized(), 'Authenticated administrator must pass.');
$GLOBALS['logged_in'] = false;
check(!AbilityRegistrar::authorized(), 'Capability without authenticated identity must fail.');
$GLOBALS['logged_in'] = true;

$adapter = new class {
    public array $args = [];
    public function create_server(...$args) { $this->args = $args; }
};
$registrar->register_server($adapter);
check($adapter->args[0] === 'classic-avada' && $adapter->args[9] === AbilityRegistrar::TOOLS, 'Adapter tool allowlist mismatch.');
check(($adapter->args[12])(), 'Server permission check must use the same policy.');

$context = (new RuntimeContext())->inspect();
check($context['theme']['matches_target'] && $context['builder']['matches_target'], 'Target version detection failed.');
check(!$context['core']['installed'] && !$context['write_tools_enabled'] && !$context['compatibility_verified'], 'Missing dependency or compatibility reporting incorrect.');

$inspector = new RegistryInspector();
check(!$inspector->list_elements()['registry_ready'], 'Empty registry must be reported as unavailable.');
check($inspector->diagnostics()['reason']==='registry_global_absent','Absent registry reason not reported.');
$GLOBALS['shortcode_tags']=['fusion_title'=>static fn()=>null,'third_party'=>static fn()=>null];
$GLOBALS['all_fusion_builder_elements']=[];
check($inspector->diagnostics()['reason']==='registry_global_empty'&&$inspector->diagnostics()['render_shortcode_count']===1,'Empty schema registry must be distinguished from rendering callbacks.');
check($inspector->element_schema('fusion_title')->code==='avada_mcp_registry_uninitialized','Uninitialized registry incorrectly treated as missing element.');
$GLOBALS['all_fusion_builder_elements']=new stdClass();
check($inspector->diagnostics()['reason']==='registry_global_not_array','Unexpected registry type not diagnosed.');
$GLOBALS['all_fusion_builder_elements']=['invalid'=>'not a definition'];
check($inspector->diagnostics()['reason']==='no_valid_definition_entries'&&!$inspector->list_elements()['registry_ready'],'Invalid definition rows accepted.');
$GLOBALS['all_fusion_builder_elements'] = [
    'fusion_title' => ['name' => '<b>Title</b>', 'params' => [
        ['param_name' => 'size', 'type' => 'select', 'default' => '1', 'value' => ['1' => 'H1']],
        ['param_name' => 'api_token', 'default' => 'TEST_SECRET'],
        ['type' => 'notice'],
    ]],
    'fusion_button' => ['name' => 'Button', 'params' => []],
];
$listing = $inspector->list_elements(['limit' => 1]);
check($listing['total'] === 2 && $listing['items'][0]['id'] === 'fusion_button' && $listing['next_offset'] === 1, 'Pagination and sort incorrect.');
check($inspector->list_elements(['search' => 'TITLE'])['total'] === 1, 'Search failed.');
check($inspector->list_elements(['offset' => 100])['next_offset'] === null, 'Out-of-range offset failed.');
$schema = $inspector->element_schema('fusion_title');
check($schema['label'] === 'Title' && count($schema['fields']) === 1, 'Schema or secret field filtering failed.');
check($schema['fields'][0]['has_default'] && $schema['fields'][0]['details']['default'] === '1', 'Design default projection failed.');
check($inspector->element_schema('missing')->code==='avada_mcp_element_unavailable', 'Missing element must fail explicitly after registry is ready.');
check($inspector->diagnostics()['ready']&&$inspector->diagnostics()['valid_definition_count']===2&&!$inspector->diagnostics()['initialization_forced'],'Ready registry diagnostics failed.');
$options = $inspector->list_global_options();
check($options['total'] === 2 && strpos(json_encode($options), 'TEST_SECRET') === false, 'Global option secret filtering failed.');
check($inspector->list_global_options(['search' => 'width'])['total'] === 1, 'Global option search failed.');
$GLOBALS['template'] = 'Other';
check(!$inspector->list_elements()['registry_ready'], 'Unrelated theme must not expose stale Avada registry.');

echo "Foundation contract tests passed.\n";
