<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Local, bounded dependency detection. No license checks or network calls. */
final class RuntimeContext {
    public const TARGETS = [
        'theme' => '7.17.2',
        'builder' => '3.17.2',
        'core' => '5.17.2',
    ];

    // Observed on licensed staging; not a certified compatibility matrix.
    public const STAGING_OBSERVED = ['theme'=>'7.17.3','builder'=>'3.17.3','core'=>'5.17.3'];

    public function inspect(): array {
        if (!function_exists('get_plugins') || !function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $theme = wp_get_theme(get_template());
        $classic = strtolower(get_template()) === 'avada';
        $theme_version = $classic ? (string) $theme->get('Version') : '';
        $installed = get_plugins();

        return [
            'mcp_version' => defined('AVADA_MCP_VERSION') ? AVADA_MCP_VERSION : 'development',
            'wordpress_version' => (string) get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'abilities_available' => function_exists('wp_register_ability'),
            'adapter_available' => class_exists('WP\\MCP\\Core\\McpAdapter'),
            'theme' => [
                'active' => $classic,
                'version' => $theme_version,
                'target' => self::TARGETS['theme'],
                'matches_target' => $classic && $theme_version === self::TARGETS['theme'],
            ],
            'builder' => $this->plugin_status($installed, 'fusion-builder/fusion-builder.php', 'builder'),
            'core' => $this->plugin_status($installed, 'fusion-core/fusion-core.php', 'core'),
            'builder_api_loaded' => function_exists('fusion_builder_map'),
            'registry_diagnostics' => (new RegistryInspector())->diagnostics(),
            'staging_observed_versions' => self::STAGING_OBSERVED,
            'integration_context' => [
                'woocommerce_loaded'=>class_exists('WooCommerce'),
                'product_post_type_registered'=>function_exists('post_type_exists')?post_type_exists('product'):null,
                'product_cat_registered'=>function_exists('taxonomy_exists')?taxonomy_exists('product_cat'):null,
                'product_tag_registered'=>function_exists('taxonomy_exists')?taxonomy_exists('product_tag'):null,
                'acf_loaded'=>function_exists('acf_get_field'),
            ],
            'global_options_api_loaded' => is_callable(['Avada_Options', 'get_option_fields']),
            'write_tools_enabled' => DraftWriteGate::authorized(),
            'draft_write_scope' => DraftWriteGate::authorized()?DraftWriteGate::mode():'closed',
            'compatibility_verified' => false,
        ];
    }

    private function plugin_status(array $installed, string $file, string $key): array {
        $present = isset($installed[$file]);
        $version = $present ? (string) ($installed[$file]['Version'] ?? '') : '';
        return [
            'installed' => $present,
            'active' => $present && is_plugin_active($file),
            'version' => $version,
            'target' => self::TARGETS[$key],
            'matches_target' => $present && $version === self::TARGETS[$key],
        ];
    }
}
